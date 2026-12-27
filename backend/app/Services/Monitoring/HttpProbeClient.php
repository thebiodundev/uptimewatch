<?php

namespace App\Services\Monitoring;

interface HttpProbeClient
{
    public function probe(ValidatedEndpoint $endpoint, int $timeoutSeconds): HttpProbeResult;
}
