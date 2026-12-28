<?php

namespace App\Services\Omnichannel;

use App\Data\Omnichannel\OutboundMessageData;
use App\Data\Omnichannel\SendResult;
use App\Events\OmnichannelMessageChanged;
use App\Models\ContactIdentity;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class OutboundMessageService
{
    public function __construct(
        protected ChannelManager $channelManager
    ) {
    }

    public function send(
        Conversation $conversation,
        string $body,
        string $senderType = 'agent',
        ?int $senderUserId = null,
        bool $isAiGenerated = false,
        array $attachments = [],
        array $metadata = [],
        ?string $replyToExternalId = null,
        ?string $billingReservationToken = null,
    ): Message {
        if (!$conversation->channel_connection_id) {
            throw new RuntimeException(
                'Conversation does not have a channel connection.'
            );
        }

        if (!$conversation->contact_id) {
            throw new RuntimeException(
                'Conversation does not have a contact.'
            );
        }

        $conversation->loadMissing('channelConnection');

        $connection = $conversation->channelConnection;

        if (!$connection) {
            throw new RuntimeException(
                'Channel connection could not be found.'
            );
        }

        if (
            (int) $conversation->tenant_id
            !== (int) $connection->tenant_id
        ) {
            throw new RuntimeException(
                'Conversation and channel connection belong to different tenants.'
            );
        }

        $billing = app(\App\Services\Billing\EntitlementService::class);
        $billing->assertChannel((int)$conversation->tenant_id,(string)$connection->type);

        $identity = ContactIdentity::query()
            ->where('tenant_id', $conversation->tenant_id)
            ->where('contact_id', $conversation->contact_id)
            ->where('channel_connection_id', $connection->id)
            ->first();

        if (!$identity) {
            throw new RuntimeException(
                'No contact identity exists for this conversation and channel.'
            );
        }

        $externalContactId = trim(
            (string) $identity->external_user_id
        );

        if ($externalContactId === '') {
            throw new RuntimeException(
                'Contact identity does not have an external provider user ID.'
            );
        }

        $meter = app(\App\Services\Billing\UsageMeter::class);
        $automatic = $isAiGenerated || $senderType === 'ai';
        if ($automatic && $meter->enabled() && !$billingReservationToken) {
            throw new RuntimeException('AI reply requires a billing reservation.');
        }
        if (!$automatic && $billingReservationToken) {
            throw new RuntimeException('Non-AI messages cannot consume AI reservations.');
        }

        $message = DB::transaction(
            function () use (
                $conversation,
                $connection,
                $body,
                $senderType,
                $senderUserId,
                $isAiGenerated,
                $attachments,
                $metadata,
                $replyToExternalId, $billingReservationToken, $meter
            ): Message {
                if ($billingReservationToken) app(\App\Services\Billing\SubscriptionService::class)->lockTenant((int)$conversation->tenant_id);
                $message = new Message();

                $message->conversation_id = $conversation->id;
                $message->channel_connection_id = $connection->id;
                $message->direction = 'outbound';
                $message->sender_type = $senderType;
                $message->message_type = empty($attachments)
                    ? 'text'
                    : 'attachment';
                $message->message = $body;
                $message->is_ai_generated = $isAiGenerated;
                $message->status = 'pending';
                /*
                |--------------------------------------------------------------------------
                | Legacy website-chat compatibility
                |--------------------------------------------------------------------------
                |
                | Keep populating the original message columns while the existing
                | website widget/admin UI still coexists with the omnichannel schema.
                |
                */

                $message->sender =
                    $isAiGenerated
                    || $senderType === 'ai'
                        ? 'ai'
                        : (
                            $senderType === 'system'
                                ? 'system'
                                : 'agent'
                        );

                if ($senderUserId !== null) {
                    /*
                     * Keep both fields while the legacy website chat and the
                     * omnichannel inbox coexist.
                     */
                    $message->user_id = $senderUserId;
                    $message->sender_user_id = $senderUserId;
                }

                if ($replyToExternalId !== null) {
                    $message->external_reply_to_id = $replyToExternalId;
                }

                $message->payload = [
                    'attachments' => $attachments,
                    'metadata' => $metadata,
                ];

                $message->save();
                if ($billingReservationToken) $meter->bind($billingReservationToken,$conversation,$message,(int)($metadata['in_reply_to_message_id']??0));

                return $message;
            }
        );

        $outbound = new OutboundMessageData(
            tenantId: (int) $conversation->tenant_id,
            conversationId: (int) $conversation->id,
            channelConnectionId: (int) $connection->id,
            externalContactId: $externalContactId,
            externalThreadId: $conversation->external_thread_id,
            messageType: $message->message_type,
            text: $body,
            attachments: $attachments,
            metadata: array_merge(
                $metadata,
                [
                    'conversation_id' => $conversation->id,
                    'message_id' => $message->id,
                ]
            ),
            replyToExternalId: $replyToExternalId,
        );

        $deferCreatedBroadcast = $connection->type === 'whatsapp' && ($isAiGenerated || $senderType === 'ai');
        if (!$deferCreatedBroadcast) {
            $this->broadcastMessageChange($message, 'created');
        }

        $providerStarted = false;
        try {
            $adapter = $this->channelManager
                ->forConnection($connection);

            if ($automatic && ($connection->type === 'whatsapp' || $billingReservationToken)) {
                $conversation->refresh();
                $replyId = (int) ($metadata['in_reply_to_message_id'] ?? 0);
                $inbound = $replyId ? Message::query()->where('conversation_id', $conversation->id)->find($replyId) : null;
                if ($conversation->blocksAutomaticReply($inbound)) {
                    $message->forceFill(['status' => 'cancelled', 'error_message' => 'AI reply suppressed by human takeover.'])->save();
                    $meter->finish($billingReservationToken,'released','Human takeover before dispatch');
                    return $message;
                }
            }

            $billing->assertChannel((int)$conversation->tenant_id,(string)$connection->type);

            $providerStarted = true;
            $result = $adapter->send(
                $connection,
                $outbound
            );
        } catch (Throwable $exception) {
            $meter->finish($billingReservationToken,$providerStarted?'uncertain':'released',$providerStarted?'Provider outcome unknown':'Rejected before dispatch');
            $this->markFailedFromException(
                message: $message,
                exception: $exception
            );

            throw $exception;
        }

        if (!$result instanceof SendResult) {
            $meter->finish($billingReservationToken,'uncertain','Invalid provider result');
            $exception = new RuntimeException(
                'Channel adapter returned an invalid send result.'
            );

            $this->markFailedFromException(
                message: $message,
                exception: $exception
            );

            throw $exception;
        }

        if (!$result->successful) {
            // A failed adapter result may represent a timeout after provider acceptance.
            $preflight = in_array($result->errorCode,[
                'connection_unavailable','recipient_mismatch','human_handoff','messenger_window_closed','unsupported_message','missing_token',
                'invalid_channel_type','invalid_whatsapp_provider','whatsapp_connection_inactive','unsupported_message_type','attachments_not_supported',
                'invalid_recipient','empty_message_body','website_missing_local_message_id','website_message_not_found','connection_mismatch','conversation_not_found'
            ],true);
            $meter->finish($billingReservationToken,$preflight?'released':'uncertain',$preflight?'Adapter preflight rejection':'Unconfirmed provider failure');
            $this->markFailedFromResult(
                message: $message,
                result: $result
            );

            throw new RuntimeException(
                $result->errorMessage
                ?: 'Channel provider rejected the outbound message.'
            );
        }

        DB::transaction(
            function () use (
                $message,
                $conversation,
                $result, $meter, $billingReservationToken
            ): void {
                $status = trim($result->status) !== ''
                    ? $result->status
                    : 'sent';

                if ($billingReservationToken) {
                    $meter->finish($billingReservationToken,
                        in_array($status,['sent','delivered','read'],true)?'confirmed':'uncertain',
                        'Provider accepted outbound reply');
                }

                $message->external_message_id =
                    $result->externalMessageId;

                $message->status = $status;
                $message->provider_status = $status;
                $message->error_code = null;
                $message->error_message = null;

                if (
                    in_array(
                        $status,
                        ['sent', 'delivered', 'read'],
                        true
                    )
                    && !$message->sent_at
                ) {
                    $message->sent_at = now();
                }

                if (
                    $status === 'delivered'
                    && !$message->delivered_at
                ) {
                    $message->delivered_at = now();
                }

                if (
                    $status === 'read'
                    && !$message->read_at
                ) {
                    $message->read_at = now();
                }

                $payload = is_array($message->payload)
                    ? $message->payload
                    : [];

                $payload['provider_response'] =
                    $result->rawResponse;

                $payload['provider_metadata'] =
                    $result->metadata;

                $message->payload = $payload;
                $message->save();

                $conversation->last_message_at = now();

                if (!$conversation->first_response_at) {
                    $conversation->first_response_at = now();
                }

                $conversation->save();
            }
        );

        if ($deferCreatedBroadcast) {
            $this->broadcastMessageChange($message, 'created');
        }
        $this->broadcastMessageChange(
            message: $message,
            changeType: 'status_updated'
        );

        return $message->fresh();
    }

    protected function markFailedFromException(
        Message $message,
        Throwable $exception
    ): void {
        $message->status = 'failed';
        $message->provider_status = 'failed';
        $message->error_message = $exception->getMessage();

        $payload = is_array($message->payload)
            ? $message->payload
            : [];

        $payload['send_error'] = [
            'message' => $exception->getMessage(),
            'exception' => get_class($exception),
            'failed_at' => now()->toIso8601String(),
        ];

        $message->payload = $payload;
        $message->save();

        $this->broadcastMessageChange(
            message: $message,
            changeType: 'status_updated'
        );
    }

    protected function markFailedFromResult(
        Message $message,
        SendResult $result
    ): void {
        $message->status = 'failed';
        $message->provider_status = $result->status ?: 'failed';
        $message->error_code = $result->errorCode;
        $message->error_message = $result->errorMessage;

        $payload = is_array($message->payload)
            ? $message->payload
            : [];

        $payload['provider_response'] =
            $result->rawResponse;

        $payload['provider_metadata'] =
            $result->metadata;

        $payload['send_error'] = [
            'code' => $result->errorCode,
            'message' => $result->errorMessage,
            'failed_at' => now()->toIso8601String(),
        ];

        $message->payload = $payload;
        $message->save();

        $this->broadcastMessageChange(
            message: $message,
            changeType: 'status_updated'
        );
    }

    protected function broadcastMessageChange(
        Message $message,
        string $changeType
    ): void {
        try {
            $message->refresh();
            $message->load('conversation');

            OmnichannelMessageChanged::dispatch(
                $message,
                $changeType
            );
        } catch (Throwable $exception) {
            Log::warning(
                'Omnichannel realtime broadcast failed.',
                [
                    'message_id' => $message->id,
                    'change_type' => $changeType,
                    'error' => $exception->getMessage(),
                ]
            );
        }
    }
}
