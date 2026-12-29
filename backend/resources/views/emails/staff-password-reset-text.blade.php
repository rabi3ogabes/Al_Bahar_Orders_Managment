{!! __('password_reset.mail_greeting', ['name' => $name]) !!}

{!! __('password_reset.mail_intro', ['brand' => $brand]) !!}

{!! __('password_reset.mail_button') !!}:
{!! $url !!}

{!! __('password_reset.mail_expiry', ['minutes' => $minutes]) !!}
{!! __('password_reset.mail_ignore') !!}

{!! $brand !!}
