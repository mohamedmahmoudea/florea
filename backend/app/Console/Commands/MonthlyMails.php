<?php

namespace App\Console\Commands;

use App\Mail\ShopMails;
use App\Services\Monthly\MonthlyMailer;
use App\Support\MonthlyCode;
use Illuminate\Console\Command;

/** The same work as behind the visits, for a host with a scheduler or a day without visitors (docs/MONTHLY-CODE.md). */
class MonthlyMails extends Command
{
    protected $signature = 'florea:monthly-mails {--limit=10 : how many at most}';

    protected $description = "Send the emails about the month's code that are due now";

    public function handle(MonthlyMailer $mailer): int
    {
        $s = MonthlyCode::on();
        $why = match (true) {
            $s === null => 'the monthly code is off',
            ! ShopMails::isReady() => 'the mail server is not set up',
            MonthlyMailer::due($s) === null => 'nothing is due at this hour',
            default => null,
        };
        if ($why !== null) {
            $this->info("Nothing sent: {$why}.");

            return self::SUCCESS;
        }
        $this->info($mailer->run(max(1, min(200, (int) $this->option('limit')))).' sent.');

        return self::SUCCESS;
    }
}
