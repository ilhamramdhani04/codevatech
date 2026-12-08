@php($currentStep = array_search($ticket->status, array_keys($statuses), true))
<ol class="st-steps" aria-label="Tahapan pengerjaan servis">
    @foreach($statuses as $value => $label)
        <li class="st-step {{ $loop->index === $currentStep ? 'is-current' : ($loop->index < $currentStep ? 'is-past' : '') }}"
            data-tracking-step="{{ $value }}" @if($loop->index === $currentStep) aria-current="step" @endif>
            <span class="st-step-icon" aria-hidden="true">{{ $loop->iteration }}</span>
            <span>{{ $label }}</span>
        </li>
    @endforeach
</ol>
