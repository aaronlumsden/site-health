<?php

namespace AaronLumsden\SiteHealth;

use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

/**
 * Used disk space, read with PHP's own functions. Spatie's check shells out
 * to `df`, which fails where PHP-FPM disables proc_open (Forge isolated sites).
 */
class DiskSpaceCheck extends Check
{
    protected ?string $name = 'Disk';

    protected string $path = '.';

    protected int $warnAbove = 80;

    protected int $failAbove = 90;

    public function path(string $path): self
    {
        $this->path = $path;

        return $this;
    }

    public function warnAbove(int $percent): self
    {
        $this->warnAbove = $percent;

        return $this;
    }

    public function failAbove(int $percent): self
    {
        $this->failAbove = $percent;

        return $this;
    }

    public function run(): Result
    {
        $total = @disk_total_space($this->path);
        $free = @disk_free_space($this->path);

        if (! $total || $free === false) {
            return Result::make()->warning('Could not read the disk size.')->shortSummary('Unknown');
        }

        $used = (int) round(100 * ($total - $free) / $total);
        $result = Result::make()->meta(['used_percent' => $used])->shortSummary($used.'%');

        return match (true) {
            $used > $this->failAbove => $result->failed("The disk is almost full ({$used}% used)."),
            $used > $this->warnAbove => $result->warning("The disk is filling up ({$used}% used)."),
            default => $result->ok(),
        };
    }
}
