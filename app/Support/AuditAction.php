<?php

namespace App\Support;

/**
 * The vocabulary of the audit trail (FR-014).
 *
 * The names live in this file, not inside AuditService, so a new module adds a line
 * here and never touches the writer. The first word of a name is the entity it is
 * filed under: `student.created` lands under `student`.
 *
 * Two families:
 *
 *   <entity>.<change>  a record was created, updated, or deleted
 *   <entity>.viewed     a signed-in account read something
 *
 * Reads are recorded too, because the admin watching the system needs to know who
 * opened student records, not only who changed them. The row keeps the query keys,
 * never their values.
 */
final class AuditAction
{
    // Sign-in and the account itself.
    public const LOGIN_SUCCEEDED = 'auth.login_succeeded';

    public const LOGIN_FAILED = 'auth.login_failed';

    public const PASSWORD_CHANGED = 'auth.password_changed';

    public const LOGGED_OUT = 'auth.logged_out';

    // Records.
    public const STUDENT_CREATED = 'student.created';

    public const STUDENT_UPDATED = 'student.updated';

    public const STUDENT_DELETED = 'student.deleted';

    public const STUDENT_PHOTO_UPDATED = 'student.photo_updated';

    public const STUDENT_PHOTO_REMOVED = 'student.photo_removed';

    public const LECTURER_CREATED = 'lecturer.created';

    public const LECTURER_UPDATED = 'lecturer.updated';

    public const LECTURER_DELETED = 'lecturer.deleted';

    public const COURSE_CREATED = 'course.created';

    public const COURSE_UPDATED = 'course.updated';

    public const COURSE_DELETED = 'course.deleted';

    public const COURSE_PREREQUISITE_CREATED = 'course_prerequisite.created';

    public const COURSE_PREREQUISITE_DELETED = 'course_prerequisite.deleted';

    public const CLASS_CREATED = 'class.created';

    public const CLASS_DELETED = 'class.deleted';

    public const ACADEMIC_PERIOD_UPDATED = 'academic_period.updated';

    public const LEAVE_REQUESTED = 'leave.requested';

    public const LEAVE_APPROVED = 'leave.approved';

    public const LEAVE_REJECTED = 'leave.rejected';

    public const KRS_ITEM_ADDED = 'krs.item_added';

    public const KRS_ITEM_REMOVED = 'krs.item_removed';

    public const KRS_SUBMITTED = 'krs.submitted';

    public const KRS_ADVISOR_APPROVED = 'krs.advisor_approved';

    public const KRS_ADVISOR_REJECTED = 'krs.advisor_rejected';

    public const KRS_VALIDATED = 'krs.validated';

    public const KRS_UNVALIDATED = 'krs.unvalidated';

    public const KRS_MESSAGE_SENT = 'krs.message_sent';

    public const THESIS_SUPERVISOR_ASSIGNED = 'thesis_supervisor.assigned';

    public const THESIS_SUPERVISOR_REMOVED = 'thesis_supervisor.removed';

    public const CONSULTATION_MESSAGE_SENT = 'consultation.message_sent';

    // Reads, one per entity the API exposes.
    public const AUTH_VIEWED = 'auth.viewed';

    public const STUDENT_VIEWED = 'student.viewed';

    public const LECTURER_VIEWED = 'lecturer.viewed';

    public const COURSE_VIEWED = 'course.viewed';

    public const CLASS_VIEWED = 'class.viewed';

    public const STUDY_PROGRAM_VIEWED = 'study_program.viewed';

    public const CURRICULUM_VIEWED = 'curriculum.viewed';

    public const ACADEMIC_PERIOD_VIEWED = 'academic_period.viewed';

    public const KRS_VIEWED = 'krs.viewed';

    public const THESIS_VIEWED = 'thesis.viewed';

    public const CONSULTATION_VIEWED = 'consultation.viewed';

    public const SCHEDULE_VIEWED = 'schedule.viewed';

    public const LEAVE_VIEWED = 'leave.viewed';

    public const GRADE_VIEWED = 'grade.viewed';

    public const KHS_VIEWED = 'khs.viewed';

    public const TRANSCRIPT_VIEWED = 'transcript.viewed';

    public const PROGRESS_VIEWED = 'progress.viewed';

    public const SEMESTER_STATUS_VIEWED = 'semester_status.viewed';

    public const RETAKE_VIEWED = 'retake.viewed';

    public const GRADE_UPDATED = 'grade.updated';

    public const GRADE_PUBLISHED = 'grade.published';

    public const GRADE_LOCKED = 'grade.locked';

    public const GRADE_UNLOCKED = 'grade.unlocked';

    public const AUDIT_LOG_VIEWED = 'audit_log.viewed';

    public const SUPPORTING_ACTIVITY_CREATED = 'supporting_activity.created';

    public const SUPPORTING_ACTIVITY_VIEWED = 'supporting_activity.viewed';

    public const BILL_CREATED = 'bill.created';

    public const BILL_VIEWED = 'bill.viewed';

    public const PAYMENT_RECORDED = 'payment.recorded';

    public const PAYMENT_VIEWED = 'payment.viewed';

    public const PAYMENT_CHANNEL_VIEWED = 'payment_channel.viewed';

    public const LETTER_REQUESTED = 'letter.requested';

    public const LETTER_VALIDATED = 'letter.validated';

    public const LETTER_REJECTED = 'letter.rejected';

    public const LETTER_VIEWED = 'letter.viewed';

    public const QUESTIONNAIRE_SUBMITTED = 'questionnaire.submitted';

    public const QUESTIONNAIRE_VIEWED = 'questionnaire.viewed';

    public const ATTENDANCE_RECORDED = 'attendance.recorded';

    public const ATTENDANCE_VIEWED = 'attendance.viewed';

    // Authority (CR-2026-10 Paket A, issue #168). The mutations write before/after in the
    // details, because "who could do what" is only answerable if the old row is kept.
    public const ROLE_CREATED = 'role.created';

    public const ROLE_UPDATED = 'role.updated';

    public const ROLE_DELETED = 'role.deleted';

    public const ROLE_MATRIX_UPDATED = 'role.matrix_updated';

    public const ROLE_USER_ASSIGNED = 'role_user.assigned';

    public const ROLE_USER_REVOKED = 'role_user.revoked';

    public const ROLE_VIEWED = 'role.viewed';

    public const PERMISSION_VIEWED = 'permission.viewed';

    public const ROLE_USER_VIEWED = 'role_user.viewed';

    /**
     * The first segment under api/v1 and the read action it leaves behind.
     *
     * A path with no entry here is not recorded as a read: `/up` and `/version` are
     * build probes, not records, and they sit outside api/v1 anyway.
     */
    private const READ_BY_SEGMENT = [
        'auth' => self::AUTH_VIEWED,
        'students' => self::STUDENT_VIEWED,
        'lecturers' => self::LECTURER_VIEWED,
        'courses' => self::COURSE_VIEWED,
        'classes' => self::CLASS_VIEWED,
        'study-programs' => self::STUDY_PROGRAM_VIEWED,
        'curricula' => self::CURRICULUM_VIEWED,
        'academic-periods' => self::ACADEMIC_PERIOD_VIEWED,
        'krs' => self::KRS_VIEWED,
        'theses' => self::THESIS_VIEWED,
        'consultations' => self::CONSULTATION_VIEWED,
        'schedules' => self::SCHEDULE_VIEWED,
        'leaves' => self::LEAVE_VIEWED,
        'grades' => self::GRADE_VIEWED,
        'khs' => self::KHS_VIEWED,
        'transcript' => self::TRANSCRIPT_VIEWED,
        'progress' => self::PROGRESS_VIEWED,
        'semester-status' => self::SEMESTER_STATUS_VIEWED,
        'retakes' => self::RETAKE_VIEWED,
        'supporting-activities' => self::SUPPORTING_ACTIVITY_VIEWED,
        'questionnaires' => self::QUESTIONNAIRE_VIEWED,
        'attendances' => self::ATTENDANCE_VIEWED,
        'bills' => self::BILL_VIEWED,
        'payments' => self::PAYMENT_VIEWED,
        'payment-channels' => self::PAYMENT_CHANNEL_VIEWED,
        'letters' => self::LETTER_VIEWED,
        'audit-logs' => self::AUDIT_LOG_VIEWED,
        'roles' => self::ROLE_VIEWED,
        'permissions' => self::PERMISSION_VIEWED,
        'users' => self::ROLE_USER_VIEWED,
    ];

    /**
     * The read action for a request path such as `api/v1/students/std_1`, or null when
     * the path is not one of the exposed records.
     */
    public static function readFor(string $path): ?string
    {
        $segments = explode('/', trim($path, '/'));

        return self::READ_BY_SEGMENT[$segments[2] ?? ''] ?? null;
    }
}
