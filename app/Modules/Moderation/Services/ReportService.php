<?php

namespace App\Modules\Moderation\Services;

use App\Models\User;
use App\Modules\Moderation\Enums\ReportCategory;
use App\Modules\Moderation\Enums\ReportStatus;
use App\Modules\Moderation\Models\Report;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

class ReportService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Files a report. One open report per reporter and member; a daily cap per reporter.
     *
     * @throws InvalidArgumentException self | daily_limit
     */
    public function file(User $reporter, User $reported, ReportCategory $category, ?string $description): Report
    {
        if ($reporter->id === $reported->id) {
            throw new InvalidArgumentException('self');
        }

        $open = Report::where(['reporter_id' => $reporter->id, 'reported_user_id' => $reported->id, 'status' => ReportStatus::Open->value])->first();
        if ($open !== null) {
            // Add the new details to the existing open report instead of duplicating it.
            $open->forceFill([
                'category' => $category,
                'description' => trim(($open->description ? $open->description."\n---\n" : '').trim((string) $description)) ?: null,
            ])->save();

            return $open;
        }

        $today = Report::where('reporter_id', $reporter->id)->where('created_at', '>=', now()->subDay())->count();
        if ($today >= (int) setting('reports.max_per_day')) {
            throw new InvalidArgumentException('daily_limit');
        }

        $report = Report::create([
            'reporter_id' => $reporter->id,
            'reported_user_id' => $reported->id,
            'category' => $category,
            'description' => filled($description) ? trim($description) : null,
        ]);

        $this->audit->log('report.filed', $reported, ['report_id' => $report->id, 'category' => $category->value], $reporter);

        return $report;
    }

    public function close(Report $report, ReportStatus $status, User $moderator, string $note): void
    {
        if (! $moderator->can('reports.handle')) {
            throw new AuthorizationException;
        }
        if ($status === ReportStatus::Open || $report->status !== ReportStatus::Open) {
            throw new InvalidArgumentException('not_open');
        }
        $note = trim($note);
        if (mb_strlen($note) < 3 || mb_strlen($note) > 1000) {
            throw new InvalidArgumentException('note');
        }

        $report->forceFill(['status' => $status, 'handled_by' => $moderator->id, 'handled_at' => now(), 'resolution_note' => $note])->save();
        $this->audit->log('report.'.$status->value, $report->reported, ['report_id' => $report->id, 'note' => $note], $moderator);
    }
}
