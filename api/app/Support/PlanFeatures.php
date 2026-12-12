<?php

namespace App\Support;

/** The features a plan can include, with the labels customers see. */
class PlanFeatures
{
    public const ALL = [
        'custom_loader' => 'Custom loader',
        'geo_headers' => 'Geo headers',
        'logs' => 'Request logs',
        'cookie_keeper' => 'Cookie keeper',
        'bot_detection' => 'Bot detection',
        'alerts_email' => 'Email alerts',
        'alerts_slack' => 'Slack alerts',
        'alerts_webhook' => 'Webhook alerts',
        'multi_domain' => 'Multiple domains',
    ];
}
