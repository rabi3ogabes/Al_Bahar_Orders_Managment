<?php

return [
    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',
    'otp_sms' => 'Al Bahar: your verification code is :code. It expires in :minutes minutes. Never share this code.',
    'otp_sent' => 'We sent a verification code to your mobile.',
    // A sign-in code on a free-text WhatsApp route (an own gateway). Meta and Twilio send WhatsApp's own Authentication template instead.
    'otp_whatsapp' => '*Al Bahar*: your verification code is *:code*. It expires in :minutes minutes. Never share this code.',
    'otp_sent_whatsapp' => 'We sent a verification code to your WhatsApp.',
    'password_reset_done' => 'Your password has been reset. Please sign in.',
    'logged_out' => 'You have been signed out.',
];
