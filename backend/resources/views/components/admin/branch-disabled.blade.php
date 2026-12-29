{{--
    "Disabled branch": on the card, chip or row of a disabled branch that a list still shows because something there needs finishing (see
    App\Domain\Branches\Services\BranchLists). Pass the branch, or `:disabled` for the plain arrays of the boards. Shows nothing for an active branch.
--}}
@props(['branch' => null, 'disabled' => null])
@if ($disabled ?? ($branch?->isDisabled() ?? false))
    <span {{ $attributes->merge(['class' => 'badge-warning shrink-0']) }} title="{{ __('branches.disabled_hint') }}" data-branch-disabled>{{ __('branches.disabled_badge') }}</span>
@endif
