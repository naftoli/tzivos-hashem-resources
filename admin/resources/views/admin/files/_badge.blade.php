{{-- Status pill. $rule may be null. $removed hides it. $plainLabel is the label when a rule exists without dates. --}}
@if ($removed ?? false)
    <span class="fx-pill removed">{{ $removedText ?? 'Hidden' }}</span>
@elseif ($rule && $rule->hasCustomSchedule())
    <span class="fx-pill limited">Custom schedule</span>
@elseif ($rule)
    <span class="fx-pill limited">{{ $plainLabel ?? 'Own setting' }}</span>
@else
    <span class="fx-pill {{ $emptyClass ?? 'muted' }}">{{ $emptyLabel ?? 'Inherited' }}</span>
@endif
