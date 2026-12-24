{{-- Session flash messages: status (success), warning (session ended), error (danger). --}}
@if (session('status'))
    <x-ui.alert tone="success" {{ $attributes }}>{{ session('status') }}</x-ui.alert>
@endif
@if (session('warning'))
    <x-ui.alert tone="warning" {{ $attributes }} data-session-expired>{{ session('warning') }}</x-ui.alert>
@endif
@if (session('error'))
    <x-ui.alert tone="danger" {{ $attributes }}>{{ session('error') }}</x-ui.alert>
@endif
