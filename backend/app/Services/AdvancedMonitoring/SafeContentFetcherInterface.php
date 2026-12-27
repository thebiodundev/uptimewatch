<?php

namespace App\Services\AdvancedMonitoring;

interface SafeContentFetcherInterface
{
    public function fetch(string $url, int $timeoutSeconds, int $maxBytes): ContentFetchResult;
}
