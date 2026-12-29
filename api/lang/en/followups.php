<?php

/*
 * Follow-up emails and SMS, in English. Each message is one key: an email has subject, lines, action and
 * reason; a message that is also (or only) an SMS has sms. Placeholders such as :container are filled by the
 * rule that sends the message (App\Services\FollowUps\Rules). Keep both languages in step: lang/bn/followups.php.
 */
return [
    'greeting' => 'Hi :name,',
    'greeting_plain' => 'Hello,',
    'salutation' => 'The Trackr team',
    'unsubscribe' => "Don't want reminders like this? [Unsubscribe](:url).",

    'unverified_1' => [
        'subject' => 'Confirm your email to start using Trackr',
        'lines' => [
            'You created a Trackr account, but your email address is not confirmed yet.',
            'Until it is, you cannot create a container. It takes one click: sign in and press "Resend email" at the top of the dashboard to get a fresh link.',
        ],
        'action' => 'Open Trackr',
        'reason' => "You're receiving this because you created a Trackr account and have not confirmed your email.",
    ],
    'unverified_3' => [
        'subject' => 'Your Trackr account is still waiting for you',
        'lines' => [
            'Your email address is still not confirmed, so server-side tracking for your site has not started.',
            'Sign in, press "Resend email" at the top of the dashboard, and open the link we send. The link in an older email may have expired.',
        ],
        'action' => 'Open Trackr',
        'reason' => "You're receiving this because you created a Trackr account and have not confirmed your email.",
        'sms' => 'Trackr BD: your email is not confirmed yet. Sign in at :site and press Resend email to finish.',
    ],
    'unverified_7' => [
        'subject' => 'Last reminder: confirm your Trackr email',
        'lines' => [
            'This is our last reminder. Your Trackr account is ready, but your email address was never confirmed.',
            'If you still want server-side tracking, sign in and press "Resend email". If not, ignore this email and we will not write about it again.',
        ],
        'action' => 'Open Trackr',
        'reason' => "You're receiving this because you created a Trackr account and have not confirmed your email.",
    ],

    'no_container_1' => [
        'subject' => 'Create your first container',
        'lines' => [
            'Your Trackr account is ready, but it has no container yet. A container is the server that receives your tracking.',
            'Creating one takes about a minute: give it a name and paste the config string from your GTM server container.',
        ],
        'action' => 'Create a container',
        'reason' => "You're receiving this because your Trackr account has no container yet.",
    ],
    'no_container_4' => [
        'subject' => 'Still want server-side tracking?',
        'lines' => [
            'You signed up for Trackr a few days ago and have not created a container.',
            'Server-side tracking sends your GA4 and Meta events from your own domain, so ad blockers and browser limits lose fewer of them. The Free plan is enough to try it.',
            'Stuck somewhere? Reply to this email and we will help.',
        ],
        'action' => 'Create a container',
        'reason' => "You're receiving this because your Trackr account has no container yet.",
    ],

    'awaiting_config_1' => [
        'subject' => ':container is waiting for its GTM config',
        'lines' => [
            'You created the container :container, but it has not started: it still needs the config string from your GTM server container.',
            'In Google Tag Manager, open your server container, go to Admin → Container Settings → Manually provision tagging server, copy the Container Config, and paste it on the container page.',
        ],
        'action' => 'Paste the config',
        'reason' => "You're receiving this because one of your Trackr containers is not set up yet.",
    ],
    'awaiting_config_3' => [
        'subject' => ':container is still not running',
        'lines' => [
            'Your container :container was created :days days ago and is still not running.',
            'It needs one thing: the Container Config string from your GTM server container. The container page shows where to find it, step by step.',
            'If you do not have a GTM server container yet, reply to this email and we will walk you through it.',
        ],
        'action' => 'Paste the config',
        'reason' => "You're receiving this because one of your Trackr containers is not set up yet.",
    ],

    'away_3' => [
        'subject' => 'Your Trackr setup is not finished',
        'lines' => [
            'You have not opened Trackr for a few days, and your tracking is not receiving data yet.',
            'The dashboard shows the next step for your account. Most setups take less than ten minutes from here.',
        ],
        'action' => 'Continue setup',
        'reason' => "You're receiving this because your Trackr setup is not finished.",
    ],

    'domain_disconnected' => [
        'subject' => ':host is disconnected: tracking has stopped',
        'lines' => [
            'The DNS record of :host no longer points to Trackr, so tracking requests sent to it are not reaching your container :container.',
            'Put the record back at your DNS provider: the container page shows the exact record. Tracking starts again by itself once the record is right. Nothing is lost on our side.',
            'If you removed the domain on purpose, delete it on the container page and these alerts stop.',
        ],
        'action' => 'See the DNS record',
        'reason' => "You're receiving this service alert because you own a Trackr workspace. It is sent even if you unsubscribed from other emails.",
        'sms' => 'Trackr BD: :host is disconnected, tracking has stopped. Restore its DNS record. Details: :site',
    ],
    'data_stopped' => [
        'subject' => ':container has received no data for :hours hours',
        'lines' => [
            'Your container :container was receiving tracking requests, but none have arrived for the last :hours hours.',
            'Common causes: the GTM web container was changed or unpublished, the tracking script was removed from the site, or the site is down. Open the container page to see its recent requests.',
        ],
        'action' => 'Open the container',
        'reason' => "You're receiving this because one of your Trackr containers stopped receiving data.",
        'sms' => 'Trackr BD: :container has received no tracking data for :hours hours. Check your site and GTM. Details: :site',
    ],

    // SMS only: the app already emails about overdue payments and usage limits.
    'payment_due' => [
        'sms' => 'Trackr BD: the payment for :workspace is overdue. Pay now to keep your plan: :site/billing',
    ],
    'limit_reached' => [
        'sms' => 'Trackr BD: :workspace has used all its monthly requests, so tracking is paused. Upgrade to resume: :site/billing',
    ],
];
