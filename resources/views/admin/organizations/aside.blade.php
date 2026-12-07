@if ($model->demo_token)
    @php($demoUrl = route('ecosystem.show', $model->slug).'?demo='.$model->demo_token)
    <div class="space-y-1 text-xs" x-data="copyText(@js($demoUrl))">
        <p class="font-medium text-zinc-700">Demo link</p>
        <div class="flex gap-1">
            <input readonly class="a-input font-mono text-[11px]" value="{{ $demoUrl }}">
            <button type="button" class="a-btn a-btn-sm" @click="copy()" x-text="copied ? '✓' : 'Copy'"></button>
        </div>
    </div>
@endif
