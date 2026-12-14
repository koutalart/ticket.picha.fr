<?php

declare(strict_types=1);

namespace HiEvents\Console\Commands;

use HiEvents\Exceptions\EventCampaignReportException;
use HiEvents\Services\Domain\Event\CampaignReport\EventCampaignReportService;
use HiEvents\Services\Domain\Event\DailyReport\EventDailyReportService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

class EventCampaignReportCommand extends Command
{
    protected $signature = 'events:campaign-report
        {event : ID of the event}
        {--from= : Start of the campaign, local date "Y-m-d" or "Y-m-d H:i"}
        {--to= : End of the campaign, local date "Y-m-d" or "Y-m-d H:i" (default: now)}
        {--email-campaigns= : QR campaign ids of the e-mail campaigns (one link per recipient), separated by commas}
        {--timezone= : Time zone of the dates (Indian/Mayotte by default)}
        {--json : Print the figures as JSON}';

    protected $description = 'Show the end of campaign report of an event: SMS and e-mails sent, links opened, registrations, questions answered. Sends nothing.';

    public function handle(EventCampaignReportService $service): int
    {
        $timezone = (string) ($this->option('timezone') ?: EventDailyReportService::DEFAULT_TIMEZONE);

        try {
            $from = $this->localDate('from', $timezone, true);
            $to = $this->localDate('to', $timezone, false) ?? Carbon::now($timezone);

            $report = $service->build(
                (int) $this->argument('event'),
                $from,
                $to,
                $this->idList((string) $this->option('email-campaigns')),
                $timezone,
            );
        } catch (EventCampaignReportException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line($this->option('json')
            ? (string) json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            : $report->text);

        return self::SUCCESS;
    }

    /**
     * @throws EventCampaignReportException
     */
    private function localDate(string $option, string $timezone, bool $required): ?Carbon
    {
        $value = trim((string) $this->option($option));
        if ($value === '') {
            if ($required) {
                throw new EventCampaignReportException(__('Give the start of the campaign with --from'));
            }

            return null;
        }

        try {
            $date = Carbon::parse($value, $timezone);
        } catch (Throwable) {
            throw new EventCampaignReportException(__('Invalid date: :value', ['value' => $value]));
        }

        $isDateOnly = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;

        return $isDateOnly && $option === 'to' ? $date->endOfDay() : $date;
    }

    /**
     * @return int[]
     */
    private function idList(string $value): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', preg_split('/\s*,\s*/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: []),
            fn (int $id) => $id > 0,
        )));
    }
}
