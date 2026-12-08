<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Schedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'old_id',
        'subject_id',
        'teacher_id',
        'department_id',
        'group_id',
        'semester',
        'credits',
        'study_year',
        'order',
        'scheduled_at',
        'distance_control_1_date',
        'distance_control_2_date',
        'is_active',
        'has_coursework',
        'methodical_path',
        'methodical_name',
        'methodical_mime',
        'methodical_size',
    ];

    protected $casts = [
        'semester' => 'integer',
        'credits' => 'float',
        'study_year' => 'integer',
        'order' => 'integer',
        'scheduled_at' => 'datetime',
        'distance_control_1_date' => 'date',
        'distance_control_2_date' => 'date',
        'is_active' => 'boolean',
        'has_coursework' => 'boolean',
    ];

    protected $appends = [
        'display_name'
    ];

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function scopeForTeachingUser($query, $user)
    {
        if (! $user) {
            return $query->whereRaw('0 = 1');
        }

        if ($user->isDepartment()) {
            $department = $user->ownedDepartment();

            return $department
                ? $query->where('department_id', $department->id)
                : $query->whereRaw('0 = 1');
        }

        if ($user->isFaculty()) {
            $faculty = $user->ownedFaculty();

            return $faculty
                ? $query->whereHas('department', fn ($q) => $q->where('faculty_id', $faculty->id))
                : $query->whereRaw('0 = 1');
        }

        if ($user->seesAllTeachingRecords()) {
            return $query;
        }

        return $query->where('teacher_id', $user->id);
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * Отношение к силлабусам (many-to-many)
     */
    public function syllabuses()
    {
        return $this->belongsToMany(Syllabus::class, 'schedule_syllabus')
                    ->withTimestamps();
    }

    /**
     * Отношение к урокам (many-to-many)
     */
    public function lessons()
    {
        return $this->belongsToMany(Lesson::class, 'lesson_schedule')
                    ->withPivot(['order', 'duration', 'start_time', 'end_time', 'room', 'notes'])
                    ->withTimestamps()
                    ->orderBy('lesson_schedule.order');
    }

    /**
     * Отношение к тесту (one-to-one) - для обратной совместимости
     */
    public function test()
    {
        return $this->hasOne(Test::class);
    }

    /**
     * Отношение к тестам (one-to-many) - для подсчета количества
     */
    public function tests()
    {
        return $this->hasMany(Test::class);
    }

    /**
     * Отношение к оценкам (one-to-many)
     */
    public function grades()
    {
        return $this->hasMany(Grade::class);
    }

    /**
     * Отношение к курсовой работе (one-to-one)
     */
    public function courseworkTask()
    {
        return $this->hasOne(CourseworkTask::class);
    }

    /**
     * Получить отображаемое имя расписания
     */
    public function getDisplayNameAttribute()
    {
        return $this->subject ? $this->subject->name : 'Расписание #' . $this->id;
    }
}
