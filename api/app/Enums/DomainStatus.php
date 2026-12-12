<?php

namespace App\Enums;

enum DomainStatus: string
{
    case PendingDns = 'pending_dns';
    case DnsMismatch = 'dns_mismatch';
    case ProxiedDetected = 'proxied_detected';
    case CaaBlocked = 'caa_blocked';
    case DnsOk = 'dns_ok';
    case Issuing = 'issuing';
    case Active = 'active';
    case AcmeFailed = 'acme_failed';
    case ExpiredUnverified = 'expired_unverified';
    /** More custom domains than the plan allows, after the 14-day grace. Not routed. */
    case OverLimit = 'over_limit';

    /** States in which the scheduler keeps re-checking DNS. */
    public function isChecking(): bool
    {
        return in_array($this, [self::PendingDns, self::DnsMismatch, self::ProxiedDetected, self::CaaBlocked], true);
    }

    public function isFailure(): bool
    {
        return in_array($this, [self::DnsMismatch, self::ProxiedDetected, self::CaaBlocked, self::AcmeFailed, self::ExpiredUnverified], true);
    }
}
