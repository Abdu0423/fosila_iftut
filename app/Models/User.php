<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'old_id',
        'id_dn',
        'name',
        'last_name',
        'middle_name',
        'email',
        'password',
        'role_id',
        'group_id',
        'address',
        'phone',
        'avatar',
        'dad_phone',
        'mom_phone',
        'email_verified_at',
        'last_login_at',
        'must_change_password',
        'credentials_sent',
        'locale',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'last_login_at' => 'datetime',
        'must_change_password' => 'boolean',
        'credentials_sent' => 'boolean',
    ];

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function courses()
    {
        return $this->hasMany(Course::class, 'teacher_id');
    }

    public function enrolledCourses()
    {
        return $this->belongsToMany(Course::class, 'course_student');
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function avatarUrl(): ?string
    {
        if (! $this->avatar) {
            return null;
        }

        if (str_starts_with($this->avatar, 'http://') || str_starts_with($this->avatar, 'https://') || str_starts_with($this->avatar, '/')) {
            return $this->avatar;
        }

        return Storage::disk('public')->url($this->avatar);
    }

    public function lessons()
    {
        return $this->hasMany(Lesson::class, 'teacher_id');
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class, 'teacher_id');
    }

    public function isAdmin()
    {
        // Если роль не загружена, загружаем её
        if (!$this->relationLoaded('role')) {
            $this->load('role');
        }
        return $this->role && $this->role->name === 'admin';
    }

    public function isTeacher()
    {
        // Если роль не загружена, загружаем её
        if (!$this->relationLoaded('role')) {
            $this->load('role');
        }
        return $this->role && $this->role->name === 'teacher';
    }

    public function isStudent()
    {
        // Если роль не загружена, загружаем её
        if (!$this->relationLoaded('role')) {
            $this->load('role');
        }
        return $this->role && $this->role->name === 'student';
    }

    public function isEducationDepartment()
    {
        // Если роль не загружена, загружаем её
        if (!$this->relationLoaded('role')) {
            $this->load('role');
        }
        return $this->role && $this->role->name === 'education_department';
    }

    public function isRegistrationCenter()
    {
        // Если роль не загружена, загружаем её
        if (!$this->relationLoaded('role')) {
            $this->load('role');
        }
        return $this->role && $this->role->name === 'registration_center';
    }

    public function isDepartment()
    {
        if (!$this->relationLoaded('role')) {
            $this->load('role');
        }
        return $this->role && $this->role->name === 'department';
    }

    public function isFaculty()
    {
        if (!$this->relationLoaded('role')) {
            $this->load('role');
        }
        return $this->role && $this->role->name === 'faculty';
    }

    public function homePath(): string
    {
        if (!$this->relationLoaded('role')) {
            $this->load('role');
        }

        return match ($this->role?->name) {
            'admin' => '/admin',
            'teacher' => '/teacher/',
            'education_department' => '/education',
            'registration_center' => '/registration',
            'department' => '/department',
            'faculty' => '/faculty',
            default => '/student/',
        };
    }

    public function departmentAccount()
    {
        return $this->hasOne(Department::class, 'user_id');
    }

    public function facultyAccount()
    {
        return $this->hasOne(Faculty::class, 'user_id');
    }

    public function ownedDepartment(): ?Department
    {
        return $this->departmentAccount;
    }

    public function ownedFaculty(): ?Faculty
    {
        return $this->facultyAccount;
    }

    public function canAssignScheduleTeacher(): bool
    {
        return $this->isAdmin() || $this->isFaculty() || $this->isDepartment();
    }

    public function ownsScheduleDepartment(Schedule $schedule): bool
    {
        $department = $this->ownedDepartment();

        return $department && (int) $schedule->department_id === (int) $department->id;
    }

    public function ownsScheduleFaculty(Schedule $schedule): bool
    {
        $faculty = $this->ownedFaculty();
        if (! $faculty) {
            return false;
        }

        $department = $schedule->relationLoaded('department')
            ? $schedule->department
            : $schedule->department()->first(['id', 'faculty_id']);

        return $department && (int) $department->faculty_id === (int) $faculty->id;
    }

    public function canAccessSchedule(Schedule $schedule): bool
    {
        if ($this->isDepartment()) {
            return $this->ownsScheduleDepartment($schedule);
        }

        if ($this->isFaculty()) {
            return $this->ownsScheduleFaculty($schedule);
        }

        if ($this->seesAllTeachingRecords()) {
            return true;
        }

        return (int) $schedule->teacher_id === (int) $this->id;
    }

    public function seesAllTeachingRecords(): bool
    {
        return $this->isAdmin()
            || $this->isDepartment()
            || $this->isFaculty()
            || $this->isEducationDepartment()
            || $this->isRegistrationCenter();
    }

    /**
     * Чаты пользователя
     */
    public function chats()
    {
        return $this->belongsToMany(Chat::class, 'chat_user')
                    ->withPivot(['role', 'joined_at', 'last_read_at', 'is_muted', 'is_active'])
                    ->withTimestamps();
    }

    /**
     * Сообщения пользователя
     */
    public function chatMessages()
    {
        return $this->hasMany(ChatMessage::class);
    }

    /**
     * Получить полное имя пользователя
     */
    public function getFullNameAttribute()
    {
        $parts = array_filter([$this->last_name, $this->name, $this->middle_name]);
        return implode(' ', $parts) ?: $this->name;
    }

    /**
     * Получить инициалы пользователя
     */
    public function getInitialsAttribute()
    {
        $initials = '';
        if ($this->last_name) $initials .= mb_substr($this->last_name, 0, 1);
        if ($this->name) $initials .= mb_substr($this->name, 0, 1);
        return mb_strtoupper($initials);
    }
}
