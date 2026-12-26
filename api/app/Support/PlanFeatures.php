<?php

namespace App\Support;

/**
 * The features a plan can include, with the labels customers see. Only what the product does today belongs
 * here: the pricing page shows each one as included, so add a key when the feature ships, not before.
 */
class PlanFeatures
{
    public const ALL = [
        'logs' => 'Request logs',
        'alerts_email' => 'Email alerts',
        'multi_domain' => 'Multiple domains',
    ];
}
