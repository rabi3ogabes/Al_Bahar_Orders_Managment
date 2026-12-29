<?php

/**
 * "Forgot password?" for staff: the dashboard sign-in pages, the e-mail with the link, and the staff / driver apps (API messages).
 * The answer to a request is the same whether or not an account exists, so no line here may say that one does or does not.
 */
return [
    'link' => 'Forgot password?',
    'title' => 'Reset your password',
    'hint' => 'Enter the e-mail address or mobile number you sign in with. We will send you a way to choose a new password.',
    'identifier' => 'E-mail or mobile number',
    'send' => 'Continue',
    'sending' => 'Sending…',
    'identifier_invalid' => 'Enter a valid e-mail address or mobile number.',
    'back_to_sign_in' => 'Back to sign in',

    // After the request: always the same answer
    'email_sent_title' => 'Check your e-mail',
    'email_sent' => 'If an active staff account uses :email, we have sent it a link to choose a new password. The link works for :minutes minutes and only once.',
    'email_sent_tip' => 'No e-mail after a few minutes? Check the spam folder, or ask an administrator to reset your password.',
    'code_title' => 'Enter the code',
    'code_sent' => 'If an active staff account uses :phone, we have sent it a 6-digit code by WhatsApp or SMS. It works for :minutes minutes.',
    'code' => '6-digit code',
    'verify' => 'Verify code',
    'verifying' => 'Checking…',
    'code_invalid' => 'This code is wrong or has expired. Check it, or ask for a new code.',
    'resend' => 'Send a new code',
    'resent' => 'If this number belongs to an active staff account, a new code is on its way.',
    'use_another' => 'Use a different e-mail or number',

    // Choosing the new password
    'new_password_title' => 'Choose a new password',
    'new_password_hint' => 'You will be signed out on every device. Then sign in again with the new password.',
    'save' => 'Save new password',
    'saving' => 'Saving…',
    'account' => 'Account',
    'link_invalid' => 'This reset link is invalid or has expired. Ask for a new one.',
    'request_new_link' => 'Ask for a new link',
    'ticket_expired' => 'This step took too long. Start again to get a new code.',
    'done' => 'Your password has been changed. Sign in with your new password.',
    'throttled' => 'Too many attempts. Try again in :minutes minutes.',

    // The e-mail
    'mail_subject' => 'Reset your :brand dashboard password',
    'mail_greeting' => 'Hello :name,',
    'mail_intro' => 'Someone asked to reset the password of your :brand dashboard account. To choose a new password, use the button below.',
    'mail_button' => 'Choose a new password',
    'mail_expiry' => 'The link works for :minutes minutes and only once.',
    'mail_ignore' => 'If you did not ask for this, ignore this e-mail. Your password stays the same.',
    'mail_link_fallback' => 'If the button does not work, copy this address into your browser:',
];
