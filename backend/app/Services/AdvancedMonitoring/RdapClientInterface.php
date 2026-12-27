<?php

namespace App\Services\AdvancedMonitoring;

interface RdapClientInterface
{
    public function lookup(string $domain, bool $bypassCache = false): RdapLookupResult;
}
