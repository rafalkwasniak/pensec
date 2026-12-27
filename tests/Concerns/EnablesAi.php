<?php

namespace Tests\Concerns;

/** Opens the budget gate, which is shut unless every limit and price is set. */
trait EnablesAi
{
    /** @param array<string, mixed> $overrides */
    protected function enableAi(array $overrides = []): void
    {
        config(['ai' => array_merge(config('ai'), [
            'enabled' => true,
            'monthly_usd' => 2,
            'daily_usd' => 1,
            'report_usd' => 1,
            'price_input' => 0.30,
            'price_output' => 1.20,
            'stop_file' => sys_get_temp_dir().'/pensec-ai-stop-'.getmypid(),
        ], $overrides)]);
    }
}
