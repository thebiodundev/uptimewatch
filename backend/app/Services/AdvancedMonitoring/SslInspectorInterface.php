<?php

namespace App\Services\AdvancedMonitoring;

interface SslInspectorInterface
{
    public function inspect(string $hostname, int $port = 443, int $timeoutSeconds = 10): SslInspectionResult;
}
