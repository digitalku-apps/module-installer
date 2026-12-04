<x-installer::layout :step="$step" :steps="$steps">
    @if ($error)
        <x-dk::alert variant="danger">{{ $error }}</x-dk::alert>
    @else
        <div x-data="{
                done: {{ $total - $pending }}, total: {{ max($total, 1) }}, running: false, error: null, finished: {{ $completed ? 'true' : 'false' }},
                async run() {
                    this.running = true; this.error = null;
                    while (! this.finished) {
                        const res = await fetch({{ Js::from(route('dk.installer.migrate')) }}, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, Accept: 'application/json' } });
                        const data = await res.json().catch(() => ({ message: res.statusText }));
                        if (! res.ok) { this.error = data.message; this.running = false; return; }
                        this.done = data.done; this.total = Math.max(data.total, 1); this.finished = data.finished;
                        if (data.busy) { await new Promise(r => setTimeout(r, 1500)); }
                    }
                    window.location = {{ Js::from(route('dk.installer.index')) }};
                },
             }" x-init="finished || run()" class="space-y-4" data-migrate>
            <div class="h-3 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                <div class="h-full rounded-full bg-primary-600 transition-all" :style="`width: ${Math.round(done / total * 100)}%`"></div>
            </div>
            <p class="text-sm text-gray-600 dark:text-gray-400">
                <span x-text="done"></span> / <span x-text="total"></span> {{ __('installer::installer.migrate.items') }}
            </p>
            <template x-if="error">
                <div class="space-y-3">
                    <div class="rounded-md border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800 dark:border-danger-800 dark:bg-danger-950 dark:text-danger-200" x-text="error"></div>
                    <x-dk::button icon="refresh-cw" @click="run()">{{ __('installer::installer.retry') }}</x-dk::button>
                </div>
            </template>
            <template x-if="finished">
                <x-dk::button :href="route('dk.installer.index')" icon-trailing="arrow-right">{{ __('installer::installer.continue') }}</x-dk::button>
            </template>
        </div>
    @endif
</x-installer::layout>
