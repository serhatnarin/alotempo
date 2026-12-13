<x-mail::message>
# {{ __('Hello :name,', ['name' => $inviteeName]) }}

{{ __(':tenant has invited you to alotempo, the platform its team uses to handle calls and messages.', ['tenant' => $tenantName]) }}

<x-mail::button :url="$url">
{{ __('Accept the invitation') }}
</x-mail::button>

{{ __('The link works once and expires on :date (UTC). You will choose a password and set up two-factor authentication.', ['date' => $expiresAt->utc()->format('Y-m-d H:i')]) }}

{{ __('If you did not expect this invitation, you can ignore this e-mail.') }}
</x-mail::message>
