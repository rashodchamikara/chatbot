<x-app-layout>
<x-slot name="header"><h1 class="text-xl font-semibold">Create AI assistant</h1></x-slot>
<div class="mx-auto max-w-3xl p-6"><form method="POST" action="{{ route('admin.ai-agents.store') }}" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">@csrf
@if($errors->any())<div role="alert" class="text-red-700">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if(auth()->user()->isSuperAdmin())<label for="tenant_id" class="block font-semibold">Workspace</label><select class="w-full rounded-lg" name="tenant_id" id="tenant_id" required><option value="">Choose workspace</option>@foreach($tenants as $tenant)<option value="{{ $tenant->id }}" @selected(old('tenant_id')==$tenant->id)>{{ $tenant->name }}</option>@endforeach</select>@endif
<label for="name" class="block font-semibold">Assistant name</label><input class="w-full rounded-lg" name="name" id="name" required maxlength="191" value="{{ old('name') }}">
<label for="default_language" class="block font-semibold">Default language</label><input class="w-full rounded-lg" name="default_language" id="default_language" required maxlength="20" value="{{ old('default_language','en') }}">
<label for="instructions" class="block font-semibold">Instructions</label><textarea class="w-full rounded-lg" name="instructions" id="instructions" rows="8" maxlength="20000">{{ old('instructions') }}</textarea>
<p class="text-sm text-slate-500">The workspace's subscription determines whether another assistant can be created.</p><button class="rounded-xl bg-slate-900 px-4 py-2 font-semibold text-white">Create assistant</button> <a href="{{ route('admin.ai-agents.index') }}">Cancel</a></form></div>
</x-app-layout>
