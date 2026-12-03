<?php

namespace App\Models;

use App\Enums\SessionState;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassSession extends Model
{
    protected $fillable = ['period_id', 'offering_id', 'starts_at', 'ends_at', 'started_at', 'finalized_at', 'modality', 'event_attendance_mode', 'state', 'change_reason'];

    public function effectiveAttendanceModality(): ?string
    {
        return $this->modality === 'event' ? $this->event_attendance_mode : $this->modality;
    }

    public function scopeOverlappingTeacherSchedule(Builder $query, int $teacherId, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query->whereHas('offering', fn ($offering) => $offering->where('teacher_id', $teacherId))
            ->whereIn('state', [SessionState::Scheduled, SessionState::InProgress, SessionState::Completed])
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->where(fn ($query) => $query->where('state', '!=', SessionState::Completed)
                ->orWhereNull('started_at')
                ->orWhereNull('finalized_at')
                ->orWhereColumn('finalized_at', '<', 'started_at')
                ->orWhere('finalized_at', '>', $start));
    }

    public function schedulingEnd(): CarbonInterface
    {
        if ($this->state === SessionState::Completed && $this->started_at && $this->finalized_at
            && $this->finalized_at >= $this->started_at && $this->finalized_at < $this->ends_at) {
            return $this->finalized_at;
        }

        return $this->ends_at;
    }

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime', 'finalized_at' => 'immutable_datetime', 'state' => SessionState::class];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AssessmentPeriod::class, 'period_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(Offering::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'session_id');
    }

    public function portals(): HasMany
    {
        return $this->hasMany(AttendancePortal::class, 'session_id');
    }

    public function absenceRequests(): HasMany
    {
        return $this->hasMany(AbsenceRequest::class, 'session_id');
    }
}
