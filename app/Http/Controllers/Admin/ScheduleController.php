<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Schedule;
use App\Models\Subject;
use App\Models\Group;
use App\Models\Department;
use App\Models\Syllabus;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $query = Schedule::with([
            'subject:id,name',
            'teacher:id,name,last_name,middle_name',
            'department:id,name,short_name',
            'group:id,name',
        ]);
        $missingDepartment = false;

        if ($user->isDepartment()) {
            $department = $user->ownedDepartment();
            if ($department) {
                $query->where('department_id', $department->id);
            } else {
                $missingDepartment = true;
                $query->whereRaw('0 = 1');
            }
        }
        
        // Поиск по предмету, учителю или группе
        if ($request->filled('search')) {
            $searchTerm = $request->search;
            $query->where(function($q) use ($searchTerm) {
                $q->whereHas('subject', function($q) use ($searchTerm) {
                    $q->where('name', 'LIKE', "%{$searchTerm}%");
                })
                ->orWhereHas('teacher', function($q) use ($searchTerm) {
                    $q->where('name', 'LIKE', "%{$searchTerm}%");
                })
                ->orWhereHas('group', function($q) use ($searchTerm) {
                    $q->where('name', 'LIKE', "%{$searchTerm}%");
                });
            });
        }

        // Фильтр по предмету
        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->subject_id);
        }

        // Фильтр по группе
        if ($request->filled('group_id')) {
            $query->where('group_id', $request->group_id);
        }

        // Фильтр по семестру
        if ($request->filled('semester')) {
            $query->where('semester', $request->semester);
        }

        // Фильтр по учебному году
        if ($request->filled('study_year')) {
            $query->where('study_year', $request->study_year);
        }

        // Фильтр по активности
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        // Сортировка
        $sortBy = $request->get('sort_by', 'scheduled_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        $schedules = $query->get();

        $subjects = $this->subjectOptions();
        $groups = $this->groupOptions();
        $departments = $this->departmentOptions();

        $teachers = collect();
        if ($user->canAssignScheduleTeacher()) {
            $teachers = User::query()
                ->whereHas('role', function ($query) {
                    $query->where('name', '!=', 'student');
                })
                ->orderBy('last_name')
                ->orderBy('name')
                ->orderBy('middle_name')
                ->get(['id', 'name', 'last_name', 'middle_name'])
                ->map(function (User $person) {
                    $title = trim(implode(' ', array_filter([
                        $person->last_name,
                        $person->name,
                        $person->middle_name,
                    ])));

                    return [
                        'id' => $person->id,
                        'name' => $title !== '' ? $title : $person->name,
                    ];
                })
                ->values();
        }

        return spa('Admin/Schedules/Index', [
            'schedules' => $schedules,
            'subjects' => $subjects,
            'groups' => $groups,
            'departments' => $departments,
            'teachers' => $teachers,
            'canAssignTeacher' => $user->canAssignScheduleTeacher(),
            'missingDepartment' => $missingDepartment,
            'filters' => [
                'search' => $request->search ?? '',
                'subject_id' => $request->subject_id ?? '',
                'group_id' => $request->group_id ?? '',
                'semester' => $request->semester ?? '',
                'study_year' => $request->study_year ?? '',
                'is_active' => $request->is_active ?? '',
                'sort_by' => $sortBy,
                'sort_order' => $sortOrder,
            ]
        ]);
    }

    public function assignTeacher(Request $request, Schedule $schedule)
    {
        $user = $request->user();
        if (! $user->canAssignScheduleTeacher()) {
            abort(403, 'Нельзя назначить учителя');
        }

        if ($user->isDepartment() && ! $user->ownsScheduleDepartment($schedule)) {
            abort(403, 'Можно назначить учителя только на расписание своей кафедры');
        }

        $validated = $request->validate([
            'teacher_id' => 'nullable|exists:users,id',
        ]);

        $teacherId = $validated['teacher_id'] ?? null;
        if ($teacherId) {
            $teacher = User::with('role')->find($teacherId);
            if (! $teacher || $teacher->isStudent()) {
                return back()->withErrors([
                    'teacher_id' => 'Нельзя назначить студента',
                ]);
            }
        }

        $schedule->update(['teacher_id' => $teacherId]);

        return redirect()->route('admin.schedules.index')
            ->with('success', 'Учитель назначен');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $subjects = $this->subjectOptions();
        $groups = $this->groupOptions();
        $departments = $this->departmentOptions();
        $syllabuses = Syllabus::with(['creator'])->get();
        $lessons = Lesson::with(['subject'])->get();

        // \Log::info('Schedule Create - Data loaded', [
        //     'subjects_count' => $subjects->count(),
        //     'groups_count' => $groups->count(),
        //     'teachers_count' => $teachers->count()
        // ]);

        return spa('Admin/Schedules/Create', [
            'subjects' => $subjects,
            'groups' => $groups,
            'departments' => $departments,
            'syllabuses' => $syllabuses,
            'lessons' => $lessons,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $this->validateSchedulePayload($request);

        $schedule = Schedule::create($validated);

        // Привязываем силлабусы к расписанию
        if ($request->filled('syllabus_ids')) {
            $schedule->syllabuses()->attach($request->syllabus_ids);
        }

        // Привязываем уроки к расписанию
        if ($request->filled('lesson_ids')) {
            $lessonData = [];
            foreach ($request->lesson_ids as $index => $lessonId) {
                $lessonData[$lessonId] = ['order' => $index + 1];
            }
            $schedule->lessons()->attach($lessonData);
        }

        return redirect()->route('admin.schedules.index')
            ->with('success', 'Расписание успешно создано!');
    }

    /**
     * Display the specified resource.
     */
    public function show(Schedule $schedule)
    {
        $this->assertDepartmentSchedule($schedule);
        $schedule->load(['subject', 'teacher', 'department', 'group', 'syllabuses.creator', 'lessons.subject']);

        return spa('Admin/Schedules/Show', [
            'schedule' => $schedule
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Schedule $schedule)
    {
        $this->assertDepartmentSchedule($schedule);
        $schedule->load(['subject', 'teacher', 'department', 'group', 'syllabuses', 'lessons', 'tests' => function($query) {
            $query->whereIn('exam_type', ['periodic', 'final'])->orderBy('exam_type')->orderBy('id');
        }]);
        
        $subjects = $this->subjectOptions($schedule->subject_id);
        $groups = $this->groupOptions($schedule->group_id);
        $departments = $this->departmentOptions($schedule->department_id);
        $syllabuses = Syllabus::with(['creator'])->get();
        $lessons = Lesson::with(['subject'])->get();

        // Форматируем экзамены для удобного отображения
        $exams = [
            'periodic_exam_1' => $schedule->tests->where('exam_type', 'periodic')->first() ?? null,
            'periodic_exam_2' => $schedule->tests->where('exam_type', 'periodic')->skip(1)->first() ?? null,
            'final_exam' => $schedule->tests->where('exam_type', 'final')->first() ?? null,
        ];

        return spa('Admin/Schedules/Edit', [
            'schedule' => $schedule,
            'subjects' => $subjects,
            'groups' => $groups,
            'departments' => $departments,
            'syllabuses' => $syllabuses,
            'lessons' => $lessons,
            'exams' => $exams,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Schedule $schedule)
    {
        $this->assertDepartmentSchedule($schedule);
        $validated = $this->validateSchedulePayload($request, [
            // Даты экзаменов
            'periodic_exam_1_date' => 'nullable|date',
            'periodic_exam_2_date' => 'nullable|date',
            'final_exam_date' => 'nullable|date',
        ]);

        $schedule->update($validated);

        // Обновляем связи с силлабусами
        if ($request->has('syllabus_ids')) {
            $schedule->syllabuses()->sync($request->syllabus_ids);
        }

        // Обновляем связи с уроками
        if ($request->has('lesson_ids')) {
            $lessonData = [];
            foreach ($request->lesson_ids as $index => $lessonId) {
                $lessonData[$lessonId] = ['order' => $index + 1];
            }
            $schedule->lessons()->sync($lessonData);
        }

        // Обновляем даты экзаменов
        $periodicExams = $schedule->tests()->where('exam_type', 'periodic')->orderBy('id')->get();
        $finalExam = $schedule->tests()->where('exam_type', 'final')->first();

        if ($periodicExams->count() > 0 && $request->has('periodic_exam_1_date')) {
            $periodicExams->first()->update(['exam_date' => $request->periodic_exam_1_date]);
        }
        if ($periodicExams->count() > 1 && $request->has('periodic_exam_2_date')) {
            $periodicExams->skip(1)->first()->update(['exam_date' => $request->periodic_exam_2_date]);
        }
        if ($finalExam && $request->has('final_exam_date')) {
            $finalExam->update(['exam_date' => $request->final_exam_date]);
        }

        return redirect()->route('admin.schedules.index')
            ->with('success', 'Расписание успешно обновлено!');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Schedule $schedule)
    {
        $this->assertDepartmentSchedule($schedule);
        try {
            $schedule->delete();

            return redirect()->route('admin.schedules.index')
                ->with('success', 'Расписание успешно удалено!');

        } catch (\Exception $e) {
            \Log::error('Schedule Destroy - Exception occurred', [
                'schedule_id' => $schedule->id,
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return back()->with('error', 'Ошибка при удалении расписания: ' . $e->getMessage());
        }
    }

    /**
     * Toggle the status of the specified resource.
     */
    public function toggleStatus(Schedule $schedule)
    {
        $this->assertDepartmentSchedule($schedule);
        $schedule->update(['is_active' => !$schedule->is_active]);

        return back()->with('success', 'Статус расписания изменен!');
    }

    /**
     * Perform bulk actions on selected resources.
     */
    public function bulkAction(Request $request)
    {
        $request->validate([
            'action' => 'required|in:activate,deactivate,delete',
            'ids' => 'required|array',
            'ids.*' => 'exists:schedules,id'
        ]);

        $schedules = Schedule::whereIn('id', $request->ids);

        switch ($request->action) {
            case 'activate':
                $schedules->update(['is_active' => true]);
                $message = 'Выбранные расписания активированы!';
                break;
            case 'deactivate':
                $schedules->update(['is_active' => false]);
                $message = 'Выбранные расписания деактивированы!';
                break;
            case 'delete':
                $schedules->delete();
                $message = 'Выбранные расписания удалены!';
                break;
        }

        return back()->with('success', $message);
    }

    /**
     * Duplicate the specified resource.
     */
    public function duplicate(Schedule $schedule)
    {
        $this->assertDepartmentSchedule($schedule);
        $newSchedule = $schedule->replicate();
        $newSchedule->scheduled_at = null; // Сбрасываем дату
        $newSchedule->save();

        return back()->with('success', 'Расписание успешно дублировано!');
    }

    /**
     * Export schedules to a file.
     */
    public function export(Request $request)
    {
        // Здесь можно добавить логику экспорта
        return response()->json([
            'success' => true,
            'message' => 'Экспорт будет реализован позже'
        ]);
    }

    /**
     * Show analytics page
     */
    public function analytics()
    {
        return spa('Admin/Schedules/Analytics', [
            'schedules' => Schedule::with(['subject', 'teacher', 'group'])->get()
        ]);
    }

    /**
     * Show bulk create form
     */
    public function bulkCreate()
    {
        $lessons = Lesson::with(['subject'])->get();
        $groups = $this->groupOptions();
        $departments = $this->departmentOptions();

        return spa('Admin/Schedules/BulkCreate', [
            'lessons' => $lessons,
            'groups' => $groups,
            'departments' => $departments,
        ]);
    }

    /**
     * Store bulk schedules
     */
    public function bulkStore(Request $request)
    {
        // TODO: Implement bulk store functionality
        return redirect()->route('admin.schedules.index')
            ->with('info', 'Массовое создание будет реализовано позже');
    }

    /**
     * Import schedules
     */
    public function import(Request $request)
    {
        // TODO: Implement import functionality
        return back()->with('info', 'Импорт будет реализован позже');
    }

    /**
     * Показать страницу управления уроками в расписании
     */
    public function lessons(Schedule $schedule)
    {
        $this->assertDepartmentSchedule($schedule);
        $schedule->load(['subject', 'teacher', 'department', 'group', 'lessons.subject']);
        $lessons = Lesson::with(['subject'])->get();

        return spa('Admin/Schedules/Lessons', [
            'schedule' => $schedule,
            'lessons' => $lessons
        ]);
    }

    /**
     * Добавить урок в расписание
     */
    public function addLesson(Request $request, Schedule $schedule)
    {
        $this->assertDepartmentSchedule($schedule);
        $request->validate([
            'lesson_id' => 'required|exists:lessons,id',
            'duration' => 'nullable|integer|min:15|max:240',
            'start_time' => 'nullable|date_format:H:i',
            'room' => 'nullable|string|max:100',
            'order' => 'nullable|integer|min:1',
            'notes' => 'nullable|string|max:500'
        ]);

        // Проверяем, что урок еще не добавлен в это расписание
        if ($schedule->lessons()->where('lesson_id', $request->lesson_id)->exists()) {
            return response()->json(['error' => 'Урок уже добавлен в это расписание'], 400);
        }

        $order = $request->order ?: ($schedule->lessons()->max('lesson_schedule.order') + 1);

        $schedule->lessons()->attach($request->lesson_id, [
            'duration' => $request->duration,
            'start_time' => $request->start_time,
            'room' => $request->room,
            'order' => $order,
            'notes' => $request->notes
        ]);

        return response()->json(['success' => true]);
    }

    /**
     * Удалить урок из расписания
     */
    public function removeLesson(Schedule $schedule, Lesson $lesson)
    {
        $this->assertDepartmentSchedule($schedule);
        $schedule->lessons()->detach($lesson->id);
        return response()->json(['success' => true]);
    }

    /**
     * Изменить порядок уроков в расписании
     */
    public function reorderLessons(Request $request, Schedule $schedule)
    {
        $this->assertDepartmentSchedule($schedule);
        $request->validate([
            'lessons' => 'required|array',
            'lessons.*.lesson_id' => 'required|exists:lessons,id',
            'lessons.*.order' => 'required|integer|min:1'
        ]);

        foreach ($request->lessons as $lessonData) {
            $schedule->lessons()->updateExistingPivot($lessonData['lesson_id'], [
                'order' => $lessonData['order']
            ]);
        }

        return response()->json(['success' => true]);
    }

    private function subjectOptions(?int $includeId = null)
    {
        return Subject::query()
            ->where(function ($query) use ($includeId) {
                $query->where('is_active', true);
                if ($includeId) {
                    $query->orWhere('id', $includeId);
                }
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    private function groupOptions(?int $includeId = null)
    {
        return Group::query()
            ->where(function ($query) use ($includeId) {
                $query->where('status', 'active');
                if ($includeId) {
                    $query->orWhere('id', $includeId);
                }
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    private function departmentOptions(?int $includeId = null)
    {
        return Department::query()
            ->where(function ($query) use ($includeId) {
                $query->where('is_active', true);
                if ($includeId) {
                    $query->orWhere('id', $includeId);
                }
            })
            ->orderBy('name')
            ->get(['id', 'name', 'short_name']);
    }

    private function validateSchedulePayload(Request $request, array $extraRules = []): array
    {
        if ($request->filled('credits') && is_string($request->input('credits'))) {
            $request->merge([
                'credits' => str_replace(',', '.', trim($request->input('credits'))),
            ]);
        }

        return $request->validate(array_merge([
            'subject_id' => 'required|exists:subjects,id',
            'department_id' => 'required|exists:departments,id',
            'group_id' => 'required|exists:groups,id',
            'semester' => 'required|integer|min:1|max:10',
            'credits' => 'required|numeric|min:0.1|max:10',
            'study_year' => 'required|integer|min:2020|max:2030',
            'scheduled_at' => 'nullable|date',
            'distance_control_1_date' => 'nullable|date',
            'distance_control_2_date' => 'nullable|date',
            'is_active' => 'boolean',
            'syllabus_ids' => 'nullable|array',
            'syllabus_ids.*' => 'exists:syllabuses,id',
            'lesson_ids' => 'nullable|array',
            'lesson_ids.*' => 'exists:lessons,id',
        ], $extraRules));
    }

    private function assertDepartmentSchedule(Schedule $schedule): void
    {
        $user = request()->user();
        if ($user && $user->isDepartment() && ! $user->ownsScheduleDepartment($schedule)) {
            abort(403, 'Доступно только расписание своей кафедры');
        }
    }
}