<?php

namespace App\Console\Commands;

use App\Leave\Balances\PostLeaveAccruals;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

class PostLeaveAccrualsCommand extends Command
{
    protected $signature = 'leave:accrue {--as-of= : Post through this date (YYYY-MM-DD)} {--organization= : Limit the run to an organization slug}';

    protected $description = 'Post due leave accruals and annual carryover';

    public function handle(PostLeaveAccruals $accruals): int
    {
        $asOf = $this->option('as-of');
        if ($asOf !== null && $asOf !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $asOf);
            if ($parsed === false || $parsed->format('Y-m-d') !== $asOf || $asOf < '1900-01-01') {
                $this->error('Provide an accrual date in YYYY-MM-DD format, from 1900 onward.');

                return self::INVALID;
            }
        }

        $slug = $this->option('organization');
        $organizations = Organization::query()->when($slug, fn ($query) => $query->where('slug', $slug))->get();
        if ($slug && $organizations->isEmpty()) {
            $this->error('Organization not found.');

            return self::FAILURE;
        }
        foreach ($organizations as $organization) {
            if ($asOf && $asOf > Date::today($organization->timezone)->toDateString()) {
                $this->error('The accrual date is in the future in '.$organization->name.'.');

                return self::INVALID;
            }
        }

        $posted = 0;
        foreach ($organizations as $organization) {
            $through = CarbonImmutable::parse($asOf ?: Date::today($organization->timezone)->toDateString(), 'UTC');
            $posted += $accruals->run($organization, $through);
        }
        $this->info("Posted {$posted} balance entries.");

        return self::SUCCESS;
    }
}
