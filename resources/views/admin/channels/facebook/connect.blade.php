<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold">Connect Facebook Messenger</h1></x-slot>
    <div class="mx-auto max-w-3xl space-y-6 px-4 py-8">
        @include('admin.channels.facebook.messages')
        <section class="cn-panel">
            <h2>One Page, one shared inbox</h2>
            <p>Choose your AI assistant, continue to Facebook, then select the Page you want to connect. Repeat to add another Page.</p>
            <p>Use the same assistant as your website or WhatsApp channel to share its existing knowledge.</p>
        </section>
        @if(auth()->user()->isSuperAdmin())
            <form method="GET" action="{{ route('admin.channels.facebook.create') }}" class="cn-panel">
                <label for="tenant">Tenant workspace</label>
                <select id="tenant" name="tenant_id" required data-assistants-url="{{ route('admin.channels.facebook.assistants') }}">
                    <option value="">Choose tenant</option>
                    @foreach($tenants as $tenant)
                        <option value="{{ $tenant->id }}" @selected($tenantId === (int) $tenant->id)>{{ $tenant->company_name ?: $tenant->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="cn-button">Load assistants</button>
            </form>
        @endif
        <form id="messenger-connect-form" method="POST" action="{{ route('admin.channels.facebook.start') }}" class="cn-panel space-y-4">
            @csrf
            <input id="messenger-tenant-id" type="hidden" name="tenant_id" value="{{ $tenantId }}">
            <label for="assistant">AI assistant and shared knowledge</label>
            <select id="assistant" name="ai_agent_id" required class="block w-full" @disabled($agents->isEmpty())>
                @if($agents->isEmpty())
                    <option value="">{{ $tenantId ? 'No AI assistants available' : 'Choose a tenant first' }}</option>
                @endif
                @foreach($agents as $agent)
                    <option value="{{ $agent->id }}">{{ $agent->name }}</option>
                @endforeach
            </select>
            <p id="messenger-assistant-status" role="status" aria-live="polite">{{ $agents->isEmpty() ? ($tenantId ? 'Create an AI assistant in this workspace before connecting a Page.' : 'Select a tenant to load its AI assistants.') : '' }}</p>
            @if(!config('messenger.enabled'))
                <p>The system administrator needs to configure Messenger before connections can be created.</p>
            @endif
            <button id="messenger-continue" type="submit" class="cn-button" data-messenger-enabled="{{ config('messenger.enabled') ? '1' : '0' }}" @disabled($agents->isEmpty() || !config('messenger.enabled'))>Continue with Facebook</button>
            <p>Facebook will ask you to approve access. Only the Page you select in the next step is connected here. You need permission to manage its messages.</p>
        </form>
        <a class="cn-muted-link" href="{{ route('admin.channels.index') }}">Back to channels</a>
    </div>
    @if(auth()->user()->isSuperAdmin())
        @push('scripts')
            <script>
                (() => {
                    const tenant = document.getElementById('tenant');
                    const assistant = document.getElementById('assistant');
                    const tenantId = document.getElementById('messenger-tenant-id');
                    const status = document.getElementById('messenger-assistant-status');
                    const button = document.getElementById('messenger-continue');
                    const form = document.getElementById('messenger-connect-form');
                    if (!tenant || !assistant || !tenantId || !status || !button || !form) return;
                    let requestNumber = 0;
                    let controller;
                    const reset = (label, message) => {
                        assistant.replaceChildren(new Option(label, ''));
                        assistant.disabled = true;
                        button.disabled = true;
                        tenantId.value = '';
                        status.textContent = message;
                    };
                    async function loadAssistants() {
                        const current = ++requestNumber;
                        if (controller) controller.abort();
                        const selected = tenant.value;
                        if (!selected) {
                            reset('Choose a tenant first', 'Select a tenant to load its AI assistants.');
                            return;
                        }
                        controller = new AbortController();
                        reset('Loading assistants...', 'Loading AI assistants for the selected tenant.');
                        try {
                            const url = new URL(tenant.dataset.assistantsUrl, window.location.href);
                            url.searchParams.set('tenant_id', selected);
                            const response = await fetch(url, {
                                headers: { Accept: 'application/json' },
                                credentials: 'same-origin',
                                cache: 'no-store',
                                signal: controller.signal
                            });
                            if (!response.ok) throw new Error('HTTP ' + response.status);
                            const data = await response.json();
                            if (current !== requestNumber || tenant.value !== selected) return;
                            if (String(data.tenant_id) !== selected || !Array.isArray(data.agents)) throw new Error('Invalid assistant response');
                            if (!data.agents.length) {
                                reset('No AI assistants available', 'Create an AI assistant in this workspace before connecting a Page.');
                                return;
                            }
                            assistant.replaceChildren(...data.agents.map(agent => new Option(agent.name, String(agent.id))));
                            tenantId.value = selected;
                            assistant.disabled = false;
                            button.disabled = button.dataset.messengerEnabled !== '1';
                            status.textContent = '';
                        } catch (error) {
                            if (current !== requestNumber || error.name === 'AbortError') return;
                            reset('Unable to load assistants', 'Could not load assistants. Click Load assistants to retry using a page reload.');
                            console.error('Messenger assistant loading failed:', error);
                        }
                    }
                    tenant.addEventListener('change', loadAssistants);
                    form.addEventListener('submit', event => {
                        if (button.disabled || assistant.disabled || !assistant.value || tenantId.value !== tenant.value) event.preventDefault();
                    });
                    if (tenant.value !== tenantId.value && (tenant.value || Number(tenantId.value))) loadAssistants();
                    window.addEventListener('pageshow', event => {
                        if (event.persisted && tenant.value !== tenantId.value) loadAssistants();
                    });
                })();
            </script>
        @endpush
    @endif
</x-app-layout>
