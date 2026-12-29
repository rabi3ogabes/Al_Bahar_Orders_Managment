<?php

namespace App\Domain\Companies\Services;

use App\Domain\Companies\Models\Company;
use App\Domain\Settings\Services\Settings;
use App\Support\DomainException;

/**
 * The owner's switches for company accounts (Settings > Company accounts; factory defaults in config/platform.php `b2b`).
 *  - b2b.enabled: the whole feature. Off: nothing shows to customers and the API answers `feature_disabled`.
 *  - b2b.pay_on_account.enabled: approved companies with a credit limit may pay later, on account.
 */
final class CompanySettings
{
    public const ENABLED = 'b2b.enabled';

    public const ON_ACCOUNT = 'b2b.pay_on_account.enabled';

    public const TERMS = 'b2b.default_terms_days';

    public const MAX_MEMBERS = 'b2b.max_members';

    public function __construct(private readonly Settings $settings) {}

    public function enabled(): bool
    {
        return filter_var($this->settings->get(self::ENABLED, false), FILTER_VALIDATE_BOOL);
    }

    public function payOnAccount(): bool
    {
        return $this->enabled() && filter_var($this->settings->get(self::ON_ACCOUNT, false), FILTER_VALIDATE_BOOL);
    }

    public function defaultTermsDays(): int
    {
        $days = (int) $this->settings->get(self::TERMS, 30);

        return in_array($days, Company::TERMS, true) ? $days : 30;
    }

    public function maxMembers(): int
    {
        return max(2, min(200, (int) $this->settings->get(self::MAX_MEMBERS, 20)));
    }

    /** @throws DomainException feature_disabled (403) while company accounts are switched off */
    public function assertEnabled(): void
    {
        if (! $this->enabled()) {
            throw DomainException::make('feature_disabled', 403);
        }
    }
}
