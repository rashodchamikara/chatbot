<?php
namespace App\Services\Omnichannel\WhatsApp;

use App\Models\ChannelConnection;
use App\Services\Omnichannel\Adapters\WhatsAppAdapter;
use App\Services\Omnichannel\InboundMessageService;

class WhatsAppBusinessEchoService
{
    public function __construct(private WhatsAppAdapter $adapter, private InboundMessageService $inbound) {}

    public function handle(array $payload): void
    {
        foreach ($payload['entry'] ?? [] as $entry) {
            if (!is_array($entry)) { continue; }
            $waba = trim((string) ($entry['id'] ?? ''));
            if ($waba === '') { continue; }
            foreach ($entry['changes'] ?? [] as $change) {
                if (!is_array($change) || ($change['field'] ?? null) !== 'smb_message_echoes') { continue; }
                $phone = trim((string) ($change['value']['metadata']['phone_number_id'] ?? ''));
                if ($phone === '') { continue; }
                $connection = ChannelConnection::query()->where('type', 'whatsapp')
                    ->where('provider', 'meta')->where('status', 'active')
                    ->where('external_account_id', $waba)->where('external_sender_id', $phone)->first();
                if (!$connection) { continue; }
                $scoped = ['object' => 'whatsapp_business_account', 'entry' => [['id' => $waba, 'changes' => [$change]]]];
                foreach ($this->adapter->parseInboundPayload($connection, $scoped) as $data) {
                    if ($data->isBusinessAppEcho) { $this->inbound->handle($data); }
                }
            }
        }
    }
}
