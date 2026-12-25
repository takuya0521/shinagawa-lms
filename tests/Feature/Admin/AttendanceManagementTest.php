<?php

namespace Tests\Feature\Admin;

use App\Enums\AttendanceStatus;
use App\Enums\DayOfWeek;
use App\Enums\Grade;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AttendanceRecord;
use App\Models\ClassGroup;
use App\Models\Course;
use App\Models\LessonSession;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TimetableSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 管理者向け出欠管理機能を確認するフィーチャーテスト。
 *
 * 出欠集計、日次訂正、生徒別詳細、訂正者記録、権限制御を検証する。
 */
final class AttendanceManagementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 管理者が出欠集計を閲覧できることを確認する。
     *
     * 前提: 出欠記録など、検証に必要なテストデータを準備する。
     * 処理: `admin.attendance.index`へGETリクエストを送信する。
     * 期待結果: HTTP 200の正常レスポンスとなる、必要な文言や対象データが画面に表示されることを確認する。
     */
    public function test_admin_can_view_attendance_summary(): void
    {
        [$lessonSession, $student, $teacher] = $this->attendanceRecordContext();

        AttendanceRecord::factory()->create([
            'lesson_session_id' => $lessonSession->id,
            'student_id' => $student->id,
            'recorded_by' => $teacher->user_id,
            'attendance_status' => AttendanceStatus::Present,
        ]);

        $admin = $this->admin();

        $this
            ->actingAs($admin)
            ->get(route('admin.attendance.index', [
                'date_from' => '2026-07-01',
                'date_to' => '2026-07-31',
            ]))
            ->assertOk()
            ->assertSeeText('出欠管理')
            ->assertSeeText($student->student_name)
            ->assertSeeText(AttendanceStatus::Present->label());
    }

    /**
     * 管理者が日次出欠訂正画面を表示できることを確認する。
     *
     * 前提: 対象仕様を再現できる入力値と状態を準備する。
     * 処理: `admin.attendance.edit`へGETリクエストを送信する。
     * 期待結果: HTTP 200の正常レスポンスとなる、必要な文言や対象データが画面に表示されることを確認する。
     */
    public function test_admin_can_open_daily_attendance_correction(): void
    {
        [$lessonSession, $student] = $this->attendanceRecordContext();
        $admin = $this->admin();

        $this
            ->actingAs($admin)
            ->get(route('admin.attendance.edit', [
                'lesson_session_id' => $lessonSession->id,
            ]))
            ->assertOk()
            ->assertSeeText($student->student_name)
            ->assertSeeText('日別出欠確認・修正');
    }

    /**
     * 管理者が出欠を訂正した際に訂正者が記録されることを確認する。
     *
     * 前提: 出欠記録など、検証に必要なテストデータを準備する。
     * 処理: `admin.attendance.update`へPUTリクエストを送信する。
     * 期待結果: 想定した画面へリダイレクトされる、データベースに期待する内容が保存されることを確認する。
     */
    public function test_admin_correction_sets_corrected_by(): void
    {
        [$lessonSession, $student, $teacher] = $this->attendanceRecordContext();
        $admin = $this->admin();

        AttendanceRecord::factory()->create([
            'lesson_session_id' => $lessonSession->id,
            'student_id' => $student->id,
            'recorded_by' => $teacher->user_id,
            'attendance_status' => AttendanceStatus::Present,
        ]);

        $this
            ->actingAs($admin)
            ->put(route('admin.attendance.update', $lessonSession), [
                'records' => [[
                    'student_id' => $student->id,
                    'attendance_status' => AttendanceStatus::Absent->value,
                    'note' => '管理者確認済み',
                ]],
            ])
            ->assertRedirect(route('admin.attendance.edit', [
                'lesson_session_id' => $lessonSession->id,
            ]));

        $this->assertDatabaseHas('attendance_records', [
            'lesson_session_id' => $lessonSession->id,
            'student_id' => $student->id,
            'attendance_status' => AttendanceStatus::Absent->value,
            'corrected_by' => $admin->id,
            'note' => '管理者確認済み',
        ]);
    }

    /**
     * 管理者が生徒別の出欠詳細を閲覧できることを確認する。
     *
     * 前提: 出欠記録など、検証に必要なテストデータを準備する。
     * 処理: `admin.students.attendance.show`へGETリクエストを送信する。
     * 期待結果: HTTP 200の正常レスポンスとなる、必要な文言や対象データが画面に表示されることを確認する。
     */
    public function test_admin_can_view_student_attendance_detail(): void
    {
        [$lessonSession, $student, $teacher] = $this->attendanceRecordContext();
        AttendanceRecord::factory()->create([
            'lesson_session_id' => $lessonSession->id,
            'student_id' => $student->id,
            'recorded_by' => $teacher->user_id,
            'attendance_status' => AttendanceStatus::Late,
        ]);

        $this
            ->actingAs($this->admin())
            ->get(route('admin.students.attendance.show', [
                'student' => $student,
                'date_from' => '2026-04-01',
                'date_to' => '2027-03-31',
            ]))
            ->assertOk()
            ->assertSeeText($student->student_name)
            ->assertSeeText(AttendanceStatus::Late->label());
    }

    /**
     * 教員が管理者向け出欠画面へアクセスできないことを確認する。
     *
     * 前提: 教員など、検証に必要なテストデータを準備する。
     * 処理: `admin.attendance.index`へGETリクエスト、`admin.attendance.edit`へGETリクエスト、
     * `admin.students.attendance.show`へGETリクエストを送信する。
     * 期待結果: 権限不足としてHTTP 403で拒否されることを確認する。
     */
    public function test_teacher_cannot_access_admin_attendance_pages(): void
    {
        $teacher = Teacher::factory()->create();
        [$lessonSession, $student] = $this->attendanceRecordContext();

        $this
            ->actingAs($teacher->user)
            ->get(route('admin.attendance.index'))
            ->assertForbidden();

        $this
            ->actingAs($teacher->user)
            ->get(route('admin.attendance.edit', [
                'lesson_session_id' => $lessonSession->id,
            ]))
            ->assertForbidden();

        $this
            ->actingAs($teacher->user)
            ->get(route('admin.students.attendance.show', $student))
            ->assertForbidden();
    }

    /**
     * 出欠管理テストに必要な授業、時間割、授業実施、生徒、出欠記録をまとめて作成する。
     *
     * @return array{0: LessonSession, 1: Student, 2: Teacher}
     */
    private function attendanceRecordContext(): array
    {
        $teacher = Teacher::factory()->create();
        $classGroup = ClassGroup::factory()->create();
        $course = Course::factory()->create([
            'teacher_id' => $teacher->id,
            'class_group_id' => $classGroup->id,
            'grade' => Grade::First,
        ]);
        $slot = TimetableSlot::factory()->create([
            'course_id' => $course->id,
            'day_of_week' => DayOfWeek::Monday,
        ]);
        $student = Student::factory()->create([
            'class_group_id' => $classGroup->id,
            'grade' => Grade::First,
        ]);
        $lessonSession = LessonSession::factory()->create([
            'timetable_slot_id' => $slot->id,
            'lesson_date' => '2026-07-27',
            'created_by' => $teacher->user_id,
        ]);

        return [$lessonSession, $student, $teacher];
    }

    /**
     * テストで使用する有効な管理者ユーザーを作成して返す。
     */
    private function admin(): User
    {
        return User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::Active,
        ]);
    }

    public function test_individual_correction_only_changes_the_selected_record(): void
    {
        [$session, $student, $teacher] = $this->attendanceRecordContext();
        $other = Student::factory()->create(['class_group_id' => $student->class_group_id, 'grade' => Grade::First]);
        $attributes = ['lesson_session_id' => $session->id, 'recorded_by' => $teacher->user_id,
            'attendance_status' => AttendanceStatus::Present, 'note' => null];
        $record = AttendanceRecord::factory()->create($attributes + ['student_id' => $student->id]);
        $second = AttendanceRecord::factory()->create($attributes + ['student_id' => $other->id]);
        $before = $second->fresh()->getAttributes();
        $this->actingAs($this->admin())->withHeader('X-LMS-Panel', 'attendance')
            ->get(route('admin.attendance.edit', ['lesson_session_id' => $session->id, 'record_id' => $record->id]))
            ->assertOk()->assertSeeText($student->student_name)->assertDontSee('records[1]', false);
        $url = route('admin.attendance.records.update', $record);
        $input = ['original_status' => 'present', 'records' => [['student_id' => $student->id,
            'attendance_status' => 'absent', 'note' => 'test']]];
        $this->putJson($url, $input)->assertOk()->assertJson(['saved' => 1]);
        $this->assertSame(AttendanceStatus::Absent, $record->fresh()->attendance_status);
        $this->putJson($url, $input)->assertStatus(422);
        $input['records'][0]['student_id'] = $other->id;
        $this->putJson($url, $input)->assertStatus(422);
        $this->assertSame($before, $second->fresh()->getAttributes());
    }
}
