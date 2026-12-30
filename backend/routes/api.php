<?php

use App\Http\Controllers\Api\V1\AcademicCatalogController;
use App\Http\Controllers\Api\V1\AdmissionController;
use App\Http\Controllers\Api\V1\AiController;
use App\Http\Controllers\Api\V1\AnalyticsController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ClassroomController;
use App\Http\Controllers\Api\V1\ClassSessionController;
use App\Http\Controllers\Api\V1\CoexistenceController;
use App\Http\Controllers\Api\V1\CommunicationController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\EvaluationController;
use App\Http\Controllers\Api\V1\FinanceController;
use App\Http\Controllers\Api\V1\GradingController;
use App\Http\Controllers\Api\V1\GroupController;
use App\Http\Controllers\Api\V1\LoanController;
use App\Http\Controllers\Api\V1\MasterScheduleController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\PiarController;
use App\Http\Controllers\Api\V1\PlanningController;
use App\Http\Controllers\Api\V1\RecoveryController;
use App\Http\Controllers\Api\V1\ResourceController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\ScheduleController;
use App\Http\Controllers\Api\V1\StudentController;
use App\Http\Controllers\Api\V1\StudentWorkController;
use App\Http\Controllers\Api\V1\SubjectController;
use App\Http\Controllers\Api\V1\SubjectOfferingController;
use App\Http\Controllers\Api\V1\TeacherAvailabilityController;
use App\Http\Controllers\Api\V1\TeacherController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/*
| API REST v1 de Kernel Aula. Consumida por la SPA web (cookie + CSRF) y por la app móvil (Bearer).
| Toda ruta protegida pasa por: auth:sanctum → usuario activo → Policy/permiso en el controlador.
*/
Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');

    // Verificación pública de documentos (código QR). Sin sesión; limitada para evitar enumeración.
    Route::get('public/documents/{code}', [DocumentController::class, 'verify'])
        ->middleware('throttle:30,1')->where('code', '[A-Za-z0-9-]{12,20}')->name('documents.verify');

    // Pre-matrícula pública: sin sesión, con código de seguimiento y clave; limitada contra abuso.
    Route::prefix('public/admissions/{institution:code}')->where(['code' => 'A\d{2}-[A-Za-z0-9]{6}'])->group(function () {
        Route::get('/', [AdmissionController::class, 'publicOptions'])->middleware('throttle:admissions-read')->name('admissions.public.options');
        Route::post('/', [AdmissionController::class, 'publicSubmit'])->middleware('throttle:admissions-submit')->name('admissions.public.submit');
        Route::get('{code}', [AdmissionController::class, 'publicTrack'])->middleware('throttle:admissions-read')->name('admissions.public.track');
        Route::post('{code}/documents', [AdmissionController::class, 'publicUpload'])->middleware('throttle:admissions-upload')->name('admissions.public.upload');
        Route::post('{code}/payments', [AdmissionController::class, 'publicPayment'])->middleware('throttle:admissions-upload')->name('admissions.public.payment');
    });

    Route::middleware(['auth:sanctum', 'active', 'password.changed', 'throttle:api'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::put('auth/password', [AuthController::class, 'changePassword'])->middleware('throttle:6,1')->name('auth.password');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::get('auth/tokens', [AuthController::class, 'tokens'])->name('auth.tokens');
        Route::delete('auth/tokens/{tokenId}', [AuthController::class, 'revokeToken'])->whereNumber('tokenId')->name('auth.tokens.revoke');

        Route::get('dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');

        Route::apiResource('users', UserController::class)->except('destroy');
        Route::patch('users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');
        Route::put('users/{user}/roles', [UserController::class, 'syncRoles'])->name('users.roles');
        Route::put('users/{user}/permissions', [UserController::class, 'syncPermissions'])->name('users.permissions');

        Route::apiResource('roles', RoleController::class)->except('destroy');
        Route::patch('roles/{role}/status', [RoleController::class, 'updateStatus'])->name('roles.status');
        Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');

        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

        // Estructura académica, docentes, grupos y asignación docente.
        Route::get('academic-catalog', AcademicCatalogController::class)->name('academic-catalog');

        Route::apiResource('subjects', SubjectController::class)->except('destroy');
        Route::patch('subjects/{subject}/status', [SubjectController::class, 'updateStatus'])->name('subjects.status');

        // Estudiantes (ficha única)
        Route::get('students/group-options', [StudentController::class, 'groupOptions'])->name('students.group-options');
        Route::get('students/guardian-lookup', [StudentController::class, 'lookupGuardian'])->name('students.guardian-lookup');
        Route::post('students/import', [StudentController::class, 'import'])->middleware('throttle:10,1')->name('students.import');
        Route::apiResource('students', StudentController::class)->except('destroy');
        Route::patch('students/{student}/status', [StudentController::class, 'updateStatus'])->name('students.status');
        Route::post('students/{student}/enrollments', [StudentController::class, 'enroll'])->name('students.enroll');
        Route::post('students/{student}/enrollments/{enrollment}/transfer', [StudentController::class, 'transfer'])->name('students.transfer');
        Route::post('students/{student}/enrollments/{enrollment}/withdraw', [StudentController::class, 'withdraw'])->name('students.withdraw');
        Route::post('students/{student}/guardians', [StudentController::class, 'storeGuardian'])->name('students.guardians.store');
        Route::put('students/{student}/guardians/{guardian}', [StudentController::class, 'updateGuardian'])->name('students.guardians.update');
        Route::delete('students/{student}/guardians/{guardian}', [StudentController::class, 'destroyGuardian'])->name('students.guardians.destroy');
        Route::get('students/{student}/observations', [StudentController::class, 'observations'])->name('students.observations.index');
        Route::post('students/{student}/observations', [StudentController::class, 'storeObservation'])->name('students.observations.store');
        Route::put('students/{student}/observations/{observation}', [StudentController::class, 'updateObservation'])->name('students.observations.update');
        Route::get('students/{student}/grades', [StudentController::class, 'grades'])->name('students.grades');
        Route::get('students/{student}/timeline', [StudentController::class, 'timeline'])->name('students.timeline');

        Route::apiResource('teachers', TeacherController::class)->except('destroy');
        Route::patch('teachers/{teacher}/status', [TeacherController::class, 'updateStatus'])->name('teachers.status');

        Route::apiResource('groups', GroupController::class)->except('destroy');
        Route::patch('groups/{group}/status', [GroupController::class, 'updateStatus'])->name('groups.status');
        Route::post('groups/{group}/subjects', [GroupController::class, 'addSubjects'])->name('groups.subjects.add');

        Route::patch('subject-offerings/{offering}', [SubjectOfferingController::class, 'update'])->name('subject-offerings.update');
        Route::delete('subject-offerings/{offering}', [SubjectOfferingController::class, 'destroy'])->name('subject-offerings.destroy');
        Route::get('subject-offerings/{offering}/candidates', [SubjectOfferingController::class, 'candidates'])->name('subject-offerings.candidates');
        Route::put('subject-offerings/{offering}/teacher', [SubjectOfferingController::class, 'assignTeacher'])->name('subject-offerings.teacher.assign');
        Route::delete('subject-offerings/{offering}/teacher', [SubjectOfferingController::class, 'removeTeacher'])->name('subject-offerings.teacher.remove');

        // Programación académica: aulas, disponibilidad docente y horario semanal.
        Route::get('classrooms', [ClassroomController::class, 'index'])->name('classrooms.index');
        Route::post('classrooms', [ClassroomController::class, 'store'])->name('classrooms.store');
        Route::put('classrooms/{classroom}', [ClassroomController::class, 'update'])->name('classrooms.update');
        Route::patch('classrooms/{classroom}/status', [ClassroomController::class, 'updateStatus'])->name('classrooms.status');

        Route::get('teachers/{teacher}/availability', [TeacherAvailabilityController::class, 'show'])->name('teachers.availability.show');
        Route::put('teachers/{teacher}/availability', [TeacherAvailabilityController::class, 'update'])->name('teachers.availability.update');

        Route::get('schedules', [ScheduleController::class, 'index'])->name('schedules.index');
        // Calificaciones.
        Route::get('grading/config', [GradingController::class, 'config'])->name('grading.config');
        Route::put('grading/assessment-periods', [GradingController::class, 'configurePeriods'])->name('grading.periods.configure');
        Route::get('grading/assessment-periods/{assessmentPeriod}/issues', [GradingController::class, 'closingIssues'])->name('grading.periods.issues');
        Route::post('grading/assessment-periods/{assessmentPeriod}/close', [GradingController::class, 'close'])->name('grading.periods.close');
        Route::get('gradebook/offerings', [GradingController::class, 'offerings'])->name('gradebook.offerings');
        Route::get('gradebook/offerings/{offering}', [GradingController::class, 'show'])->name('gradebook.show');
        Route::put('gradebook/offerings/{offering}/grades', [GradingController::class, 'saveGrades'])->name('gradebook.grades.save');
        Route::get('gradebook/offerings/{offering}/summary', [GradingController::class, 'summary'])->name('gradebook.summary');
        Route::post('assessments', [GradingController::class, 'storeAssessment'])->name('assessments.store');
        Route::put('assessments/{assessment}', [GradingController::class, 'updateAssessment'])->name('assessments.update');
        Route::delete('assessments/{assessment}', [GradingController::class, 'destroyAssessment'])->name('assessments.destroy');
        Route::get('grade-change-requests', [GradingController::class, 'changeRequests'])->name('grade-change-requests.index');
        Route::post('grade-change-requests', [GradingController::class, 'storeChangeRequest'])->name('grade-change-requests.store');
        Route::post('grade-change-requests/{gradeChangeRequest}/{decision}', [GradingController::class, 'reviewChangeRequest'])->whereIn('decision', ['approve', 'reject'])->name('grade-change-requests.review');

        // Mis clases (modo clase)
        Route::get('my-day', [ClassSessionController::class, 'myDay'])->name('my-day');
        Route::get('attendance/overview', [ClassSessionController::class, 'overview'])->name('attendance.overview');
        Route::post('class-sessions', [ClassSessionController::class, 'open'])->name('class-sessions.open');
        Route::get('class-sessions/{classSession}', [ClassSessionController::class, 'show'])->name('class-sessions.show');
        Route::put('class-sessions/{classSession}/attendance', [ClassSessionController::class, 'saveAttendance'])->name('class-sessions.attendance');
        Route::put('class-sessions/{classSession}/journal', [ClassSessionController::class, 'saveJournal'])->name('class-sessions.journal');
        Route::post('class-sessions/{classSession}/notes', [ClassSessionController::class, 'storeNote'])->name('class-sessions.notes.store');
        Route::delete('class-session-notes/{classSessionNote}', [ClassSessionController::class, 'destroyNote'])->name('class-session-notes.destroy');
        Route::get('students/{student}/attendance', [ClassSessionController::class, 'student'])->name('students.attendance');

        // Convivencia escolar (Ley 1620)
        Route::get('coexistence/options', [CoexistenceController::class, 'options'])->name('coexistence.options');
        Route::get('coexistence/referrals', [CoexistenceController::class, 'referrals'])->name('coexistence.referrals');
        Route::get('coexistence/cases', [CoexistenceController::class, 'index'])->name('coexistence.cases.index');
        Route::post('coexistence/cases', [CoexistenceController::class, 'store'])->name('coexistence.cases.store');
        Route::get('coexistence/cases/{coexistenceCase}', [CoexistenceController::class, 'show'])->name('coexistence.cases.show');
        Route::patch('coexistence/cases/{coexistenceCase}', [CoexistenceController::class, 'update'])->name('coexistence.cases.update');
        Route::post('coexistence/cases/{coexistenceCase}/entries', [CoexistenceController::class, 'storeEntry'])->name('coexistence.entries.store');
        Route::post('coexistence/cases/{coexistenceCase}/citations', [CoexistenceController::class, 'storeCitation'])->name('coexistence.citations.store');
        Route::post('coexistence/cases/{coexistenceCase}/commitments', [CoexistenceController::class, 'storeCommitment'])->name('coexistence.commitments.store');
        Route::post('coexistence/cases/{coexistenceCase}/referrals', [CoexistenceController::class, 'storeReferral'])->name('coexistence.referrals.store');
        Route::post('coexistence/cases/{coexistenceCase}/close', [CoexistenceController::class, 'close'])->name('coexistence.cases.close');
        Route::post('coexistence/cases/{coexistenceCase}/reopen', [CoexistenceController::class, 'reopen'])->name('coexistence.cases.reopen');
        Route::patch('coexistence/steps/{coexistenceCaseStep}', [CoexistenceController::class, 'updateStep'])->name('coexistence.steps.update');
        Route::patch('coexistence/citations/{coexistenceCitation}', [CoexistenceController::class, 'updateCitation'])->name('coexistence.citations.update');
        Route::patch('coexistence/commitments/{coexistenceCommitment}', [CoexistenceController::class, 'reviewCommitment'])->name('coexistence.commitments.update');
        Route::patch('coexistence/referrals/{coexistenceReferral}', [CoexistenceController::class, 'updateReferral'])->name('coexistence.referrals.update');
        Route::get('students/{student}/coexistence', [CoexistenceController::class, 'student'])->name('students.coexistence');

        // Documentos y certificados
        // Comunicar
        Route::get('planning', [PlanningController::class, 'overview'])->name('planning.overview');
        Route::get('planning/{offering}/{assessmentPeriod}', [PlanningController::class, 'show'])->whereNumber(['offering', 'assessmentPeriod'])->name('planning.show');
        Route::post('planning/{offering}/{assessmentPeriod}', [PlanningController::class, 'store'])->whereNumber(['offering', 'assessmentPeriod'])->name('planning.store');
        Route::get('planning/{offering}/{assessmentPeriod}/sources', [PlanningController::class, 'sources'])->whereNumber(['offering', 'assessmentPeriod'])->name('planning.sources');
        Route::put('lesson-plans/{plan}', [PlanningController::class, 'update'])->name('lesson_plans.update');
        Route::post('lesson-plans/{plan}/submit', [PlanningController::class, 'submit'])->name('lesson_plans.submit');
        Route::post('lesson-plans/{plan}/withdraw', [PlanningController::class, 'withdraw'])->name('lesson_plans.withdraw');
        Route::post('lesson-plans/{plan}/review', [PlanningController::class, 'review'])->name('lesson_plans.review');

        // Motor de IA: borradores con revisión humana obligatoria
        Route::prefix('ai')->name('ai.')->controller(AiController::class)->group(function () {
            Route::get('status', 'status')->name('status');
            Route::middleware(['can:ai.use', 'throttle:ai'])->group(function () {
                Route::post('lesson-plans/{plan}/draft', 'planDraft')->name('plan_draft');
                Route::post('assessments/{assessment}/questions', 'quizQuestions')->name('quiz_questions');
                Route::post('submissions/{submission}/feedback', 'submissionFeedback')->name('submission_feedback');
                Route::post('report-comments/draft', 'reportComment')->name('report_comment');
                Route::post('commission/minutes', 'commissionMinutes')->name('commission_minutes');
                Route::post('piars/{piar}/easy-read', 'piarEasyRead')->name('piar_easy_read');
            });
            Route::put('piars/{piar}/easy-read', 'savePiarEasyRead')->middleware('can:ai.use')->name('piar_easy_read.save');
            Route::post('generations/{generation}/decision', 'decide')->middleware('can:ai.use')->name('decide');
            Route::get('usage', 'usage')->middleware('can:ai.usage')->name('usage');
            Route::get('settings', 'settings')->middleware('can:ai.usage')->name('settings');
            Route::put('settings', 'saveSettings')->middleware('can:ai.manage')->name('settings.save');
        });

        // Finanzas y cartera
        Route::prefix('finance')->name('finance.')->controller(FinanceController::class)->group(function () {
            Route::get('overview', 'overview')->name('overview');
            Route::get('portfolio', 'portfolio')->name('portfolio');
            Route::get('portfolio/excel', 'portfolioExcel')->name('portfolio.excel');
            Route::post('reminders', 'remind')->name('remind');
            Route::get('payments', 'payments')->name('payments');
            Route::get('payments/excel', 'paymentsExcel')->name('payments.excel');
            Route::get('payments/{payment}/receipt', 'receipt')->name('receipt');
            Route::post('payments/{payment}/void', 'voidPayment')->name('payments.void');
            Route::get('students', 'search')->name('search');
            Route::get('family', 'family')->name('family');
            Route::get('students/{student}', 'account')->name('account');
            Route::post('students/{student}/payments', 'pay')->name('pay');
            Route::post('students/{student}/charges', 'addCharge')->name('charges.store');
            Route::post('students/{student}/benefits', 'addBenefit')->name('benefits.store');
            Route::put('students/{student}/subscriptions', 'subscriptions')->name('subscriptions');
            Route::post('students/{student}/plans', 'createPlan')->name('plans.store');
            Route::post('students/{student}/clearance', 'clearance')->name('clearance');
            Route::post('charges/{charge}/void', 'voidCharge')->name('charges.void');
            Route::delete('benefits/{benefit}', 'removeBenefit')->name('benefits.destroy');
            Route::post('plans/{plan}/cancel', 'cancelPlan')->name('plans.cancel');
            Route::get('statements', 'statements')->name('statements');
            Route::post('statements', 'importStatement')->name('statements.import');
            Route::get('statements/{statement}', 'statement')->name('statements.show');
            Route::post('statements/{statement}/match-suggested', 'matchSuggested')->name('statements.match');
            Route::post('bank-lines/{line}/match', 'matchLine')->name('lines.match');
            Route::post('bank-lines/{line}/ignore', 'ignoreLine')->name('lines.ignore');
            Route::get('configuration', 'configuration')->name('configuration');
            Route::put('concepts', 'saveConcepts')->name('concepts');
            Route::put('schedules', 'saveSchedules')->name('schedules');
            Route::post('generate', 'generate')->name('generate');
            Route::put('settings', 'saveSettings')->name('settings');
            Route::post('late-fees', 'applyLateFees')->name('late-fees');
        });
        Route::get('admissions/overview', [AdmissionController::class, 'overview'])->name('admissions.overview');
        Route::post('admissions/prepare-year', [AdmissionController::class, 'prepareYear'])->name('admissions.prepare');
        Route::put('admissions/settings', [AdmissionController::class, 'saveSettings'])->name('admissions.settings');
        Route::put('admissions/requirements', [AdmissionController::class, 'saveRequirements'])->name('admissions.requirements');
        Route::put('admissions/interview-test', [AdmissionController::class, 'saveInterviewTest'])->name('admissions.interview_test');
        Route::get('admissions/invitations', [AdmissionController::class, 'invitations'])->name('admissions.invitations');
        Route::post('admissions/invitations', [AdmissionController::class, 'invite'])->middleware('throttle:30,1')->name('admissions.invite');
        Route::post('admissions/invitations/{invitation}/resend', [AdmissionController::class, 'resendInvitation'])->middleware('throttle:30,1')->name('admissions.invitations.resend');
        Route::get('admissions/renewals', [AdmissionController::class, 'renewals'])->name('admissions.renewals');
        Route::post('admissions/renewals/generate', [AdmissionController::class, 'generateRenewals'])->name('admissions.renewals.generate');
        Route::post('admissions/renewals/enroll', [AdmissionController::class, 'enrollRenewals'])->name('admissions.renewals.enroll');
        Route::patch('admissions/renewals/{renewal}', [AdmissionController::class, 'updateRenewal'])->name('admissions.renewals.update');
        Route::get('admissions/family', [AdmissionController::class, 'family'])->name('admissions.family');
        Route::post('admissions/renewals/{renewal}/answer', [AdmissionController::class, 'answerRenewal'])->name('admissions.renewals.answer');
        Route::get('admissions/applicants', [AdmissionController::class, 'applicants'])->name('admissions.applicants');
        Route::get('admissions/applicants/{applicant}', [AdmissionController::class, 'applicant'])->name('admissions.applicants.show');
        Route::post('admissions/applicants/{applicant}/documents', [AdmissionController::class, 'staffUpload'])->name('admissions.applicants.upload');
        Route::get('admissions/applicants/{applicant}/documents/{document}', [AdmissionController::class, 'applicantDocument'])->name('admissions.applicants.document');
        Route::post('admissions/applicants/{applicant}/documents/{document}/review', [AdmissionController::class, 'reviewDocument'])->name('admissions.applicants.review');
        Route::post('admissions/applicants/{applicant}/appointments', [AdmissionController::class, 'appointments'])->name('admissions.applicants.appointments');
        Route::post('admissions/applicants/{applicant}/interview', [AdmissionController::class, 'interview'])->name('admissions.applicants.interview');
        Route::post('admissions/applicants/{applicant}/validation', [AdmissionController::class, 'validation'])->name('admissions.applicants.validation');
        Route::post('admissions/applicants/{applicant}/payments', [AdmissionController::class, 'staffPayment'])->name('admissions.applicants.payments');
        Route::get('admissions/applicants/{applicant}/payments/{payment}', [AdmissionController::class, 'applicantPayment'])->name('admissions.applicants.payment');
        Route::post('admissions/applicants/{applicant}/payments/{payment}/review', [AdmissionController::class, 'reviewPayment'])->name('admissions.applicants.payment_review');
        Route::post('admissions/applicants/{applicant}/decision', [AdmissionController::class, 'decide'])->name('admissions.applicants.decide');
        Route::post('admissions/applicants/{applicant}/withdraw', [AdmissionController::class, 'withdrawApplicant'])->name('admissions.applicants.withdraw');
        Route::post('admissions/applicants/{applicant}/enroll', [AdmissionController::class, 'enrollApplicant'])->name('admissions.applicants.enroll');
        Route::get('admissions/enrollments/{enrollment}/sheet', [AdmissionController::class, 'sheet'])->name('admissions.sheet');
        Route::get('inclusion/piars', [PiarController::class, 'index'])->name('inclusion.index');
        Route::post('inclusion/analyze', [PiarController::class, 'analyze'])->name('inclusion.analyze');
        Route::get('inclusion/students/{student}', [PiarController::class, 'show'])->name('inclusion.show');
        Route::post('inclusion/students/{student}', [PiarController::class, 'store'])->name('inclusion.store');
        Route::get('inclusion/students/{student}/pdf', [PiarController::class, 'pdf'])->name('inclusion.pdf');
        Route::post('inclusion/piars/{piar}/review', [PiarController::class, 'review'])->name('inclusion.review');
        Route::post('inclusion/piars/{piar}/acknowledge', [PiarController::class, 'acknowledge'])->name('inclusion.acknowledge');
        Route::get('analytics/options', [AnalyticsController::class, 'options'])->name('analytics.options');
        Route::get('analytics/overview', [AnalyticsController::class, 'overview'])->name('analytics.overview');
        Route::get('analytics/alerts', [AnalyticsController::class, 'alerts'])->name('analytics.alerts');
        Route::get('analytics/students/{student}', [AnalyticsController::class, 'studentAlert'])->name('analytics.students.show');
        Route::post('analytics/students/{student}/followups', [AnalyticsController::class, 'storeFollowup'])->name('analytics.students.followups.store');
        Route::get('analytics/rules', [AnalyticsController::class, 'rules'])->name('analytics.rules');
        Route::put('analytics/rules', [AnalyticsController::class, 'saveRules'])->name('analytics.rules.save');
        Route::get('analytics/commission', [AnalyticsController::class, 'commission'])->name('analytics.commission');
        Route::get('analytics/commission/export', [AnalyticsController::class, 'commissionExport'])->name('analytics.commission.export');
        Route::get('analytics/dane', [AnalyticsController::class, 'dane'])->name('analytics.dane');
        Route::get('analytics/dane/export', [AnalyticsController::class, 'daneExport'])->name('analytics.dane.export');
        Route::get('evaluation/inbox', [EvaluationController::class, 'inbox'])->name('evaluation.inbox');
        Route::get('evaluation/assessments/{assessment}', [EvaluationController::class, 'show'])->name('evaluation.show');
        Route::get('evaluation/assessments/{assessment}/rubric', [EvaluationController::class, 'rubric'])->name('evaluation.rubric');
        Route::put('evaluation/assessments/{assessment}/rubric', [EvaluationController::class, 'attachRubric'])->name('evaluation.rubric.attach');
        Route::delete('evaluation/assessments/{assessment}/rubric', [EvaluationController::class, 'detachRubric'])->name('evaluation.rubric.detach');
        Route::post('evaluation/assessments/{assessment}/rubric/library', [EvaluationController::class, 'rubricToLibrary'])->name('evaluation.rubric.library');
        Route::put('evaluation/assessments/{assessment}/rubric/scores/{sse}', [EvaluationController::class, 'scoreRubric'])->whereNumber('sse')->name('evaluation.rubric.score');
        Route::get('evaluation/assessments/{assessment}/submissions', [EvaluationController::class, 'submissions'])->name('evaluation.submissions');
        Route::put('evaluation/submissions/{submission}/review', [EvaluationController::class, 'review'])->name('evaluation.submissions.review');
        Route::get('evaluation/submissions/{submission}/file', [EvaluationController::class, 'file'])->name('evaluation.submissions.file');
        Route::get('evaluation/assessments/{assessment}/quiz', [EvaluationController::class, 'quiz'])->name('evaluation.quiz');
        Route::put('evaluation/assessments/{assessment}/quiz', [EvaluationController::class, 'saveQuiz'])->name('evaluation.quiz.save');
        Route::delete('evaluation/assessments/{assessment}/quiz', [EvaluationController::class, 'destroyQuiz'])->name('evaluation.quiz.destroy');
        Route::post('evaluation/assessments/{assessment}/quiz/publish', [EvaluationController::class, 'publishQuiz'])->name('evaluation.quiz.publish');
        Route::get('evaluation/quiz-attempts/{attempt}', [EvaluationController::class, 'attempt'])->name('evaluation.attempts.show');
        Route::put('evaluation/quiz-attempts/{attempt}', [EvaluationController::class, 'adjustAttempt'])->name('evaluation.attempts.adjust');
        Route::get('evaluation/rubrics', [EvaluationController::class, 'library'])->name('evaluation.rubrics.index');
        Route::post('evaluation/rubrics', [EvaluationController::class, 'storeRubric'])->name('evaluation.rubrics.store');
        Route::put('evaluation/rubrics/{rubric}', [EvaluationController::class, 'updateRubric'])->name('evaluation.rubrics.update');
        Route::delete('evaluation/rubrics/{rubric}', [EvaluationController::class, 'destroyRubric'])->name('evaluation.rubrics.destroy');
        Route::get('recoveries', [RecoveryController::class, 'index'])->name('recoveries.index');
        Route::post('recoveries', [RecoveryController::class, 'store'])->name('recoveries.store');
        Route::put('recoveries/rule', [RecoveryController::class, 'rule'])->name('recoveries.rule');
        Route::put('recoveries/{recovery}', [RecoveryController::class, 'update'])->name('recoveries.update');
        Route::delete('recoveries/{recovery}', [RecoveryController::class, 'destroy'])->name('recoveries.destroy');
        Route::post('recoveries/{recovery}/grade', [RecoveryController::class, 'grade'])->name('recoveries.grade');
        Route::get('homologations', [RecoveryController::class, 'homologations'])->name('homologations.index');
        Route::get('homologations/students/{student}', [RecoveryController::class, 'studentHomologations'])->name('homologations.student');
        Route::put('homologations/students/{student}', [RecoveryController::class, 'saveHomologations'])->name('homologations.save');
        // Recursos: biblioteca y banco de preguntas.
        Route::prefix('resources')->name('resources.')->controller(ResourceController::class)->group(function () {
            Route::get('options', 'options')->name('options');
            Route::get('questions', 'questions')->name('questions');
            Route::post('questions', 'storeQuestion')->middleware('throttle:60,1')->name('questions.store');
            Route::post('questions/pick', 'pickQuestions')->name('questions.pick');
            Route::post('questions/from-quiz/{assessment}', 'importQuiz')->name('questions.import');
            Route::put('questions/{question}', 'updateQuestion')->name('questions.update');
            Route::delete('questions/{question}', 'destroyQuestion')->name('questions.destroy');
            Route::post('questions/{question}/remove', 'removeQuestion')->name('questions.remove');
            Route::post('questions/{question}/restore', 'restoreQuestion')->name('questions.restore');
            Route::delete('shares/{share}', 'unshare')->name('shares.destroy');
            Route::get('suggestions/{offering}', 'suggestions')->name('suggestions');
            Route::post('units/{unit}', 'attachToUnit')->name('units.attach');
            Route::delete('units/{unit}/{resource}', 'detachFromUnit')->name('units.detach');
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
            Route::get('{resource}', 'show')->whereNumber('resource')->name('show');
            Route::post('{resource}', 'update')->whereNumber('resource')->name('update'); // POST: admite reemplazar el archivo
            Route::delete('{resource}', 'destroy')->whereNumber('resource')->name('destroy');
            Route::get('{resource}/download', 'download')->name('download');
            Route::post('{resource}/open', 'open')->name('open');
            Route::post('{resource}/rate', 'rate')->name('rate');
            Route::post('{resource}/feature', 'feature')->name('feature');
            Route::post('{resource}/remove', 'remove')->name('remove');
            Route::post('{resource}/restore', 'restore')->name('restore');
            Route::post('{resource}/share', 'share')->name('share');
        });
        // Reservas de salas y préstamo de equipos.
        Route::prefix('loans')->name('loans.')->controller(LoanController::class)->group(function () {
            Route::get('options', 'options')->name('options');
            Route::get('availability', 'availability')->name('availability');
            Route::get('agenda', 'agenda')->name('agenda');
            Route::get('mine', 'mine')->name('mine');
            Route::post('bookings', 'store')->middleware('throttle:30,1')->name('bookings.store');
            Route::post('bookings/{booking}/cancel', 'cancel')->name('bookings.cancel');
            Route::post('bookings/{booking}/deliver', 'deliver')->name('bookings.deliver');
            Route::post('bookings/{booking}/receive', 'receive')->name('bookings.receive');
            Route::get('desk', 'desk')->name('desk');
            Route::get('items', 'inventory')->name('items.index');
            Route::post('items', 'storeItem')->name('items.store');
            Route::put('items/{item}', 'updateItem')->name('items.update');
        });
        Route::get('my-resources', [ResourceController::class, 'mine'])->name('my_resources.index');
        Route::get('my-resources/{share}/download', [ResourceController::class, 'studentDownload'])->name('my_resources.download');
        Route::get('my-activities', [StudentWorkController::class, 'index'])->name('my_activities.index');
        Route::get('my-activities/{assessment}', [StudentWorkController::class, 'show'])->name('my_activities.show');
        Route::post('my-activities/{assessment}/submission', [StudentWorkController::class, 'submit'])->name('my_activities.submit');
        Route::post('my-activities/{assessment}/quiz/start', [StudentWorkController::class, 'start'])->name('my_activities.quiz.start');
        Route::put('my-activities/{assessment}/quiz', [StudentWorkController::class, 'answer'])->name('my_activities.quiz.answer');
        Route::get('communication/counters', [CommunicationController::class, 'counters'])->name('communication.counters');
        Route::get('communication/options', [CommunicationController::class, 'options'])->name('communication.options');
        Route::get('notifications', [CommunicationController::class, 'notifications'])->name('notifications.index');
        Route::post('notifications/read-all', [CommunicationController::class, 'readAllNotifications'])->name('notifications.read_all');
        Route::post('notifications/{notification}/read', [CommunicationController::class, 'readNotification'])->name('notifications.read');
        Route::get('messages/conversations', [CommunicationController::class, 'conversations'])->name('messages.conversations');
        Route::get('messages/contacts', [CommunicationController::class, 'contacts'])->name('messages.contacts');
        Route::post('messages/conversations', [CommunicationController::class, 'startConversation'])->middleware('throttle:30,1')->name('messages.start');
        Route::get('messages/conversations/{conversation}', [CommunicationController::class, 'conversation'])->name('messages.show');
        Route::post('messages/conversations/{conversation}/messages', [CommunicationController::class, 'sendMessage'])->middleware('throttle:60,1')->name('messages.send');
        Route::get('messages/settings', [CommunicationController::class, 'settings'])->name('messages.settings');
        Route::put('messages/settings', [CommunicationController::class, 'saveSettings'])->name('messages.settings.update');
        Route::get('announcements', [CommunicationController::class, 'announcementsIndex'])->name('announcements.index');
        Route::post('announcements', [CommunicationController::class, 'announcementsStore'])->middleware('throttle:20,1')->name('announcements.store');
        Route::get('announcements/{announcement}', [CommunicationController::class, 'announcementsShow'])->name('announcements.show');
        Route::post('announcements/{announcement}/acknowledge', [CommunicationController::class, 'announcementsAcknowledge'])->name('announcements.acknowledge');
        Route::get('announcements/{announcement}/recipients', [CommunicationController::class, 'announcementsRecipients'])->name('announcements.recipients');
        Route::post('announcements/{announcement}/withdraw', [CommunicationController::class, 'announcementsWithdraw'])->name('announcements.withdraw');
        Route::get('events', [CommunicationController::class, 'events'])->name('events.index');
        Route::post('events', [CommunicationController::class, 'eventsStore'])->name('events.store');
        Route::put('events/{event}', [CommunicationController::class, 'eventsUpdate'])->name('events.update');
        Route::post('events/{event}/cancel', [CommunicationController::class, 'eventsCancel'])->name('events.cancel');
        Route::get('students/{student}/weekly-summary', [CommunicationController::class, 'weeklySummary'])->name('students.weekly_summary');

        Route::get('documents/options', [DocumentController::class, 'options'])->name('documents.options');
        Route::get('documents/report-cards', [DocumentController::class, 'reportCards'])->name('documents.report_cards');
        Route::put('documents/report-cards/comments', [DocumentController::class, 'saveComment'])->name('documents.report_cards.comment');
        Route::post('documents/report-cards', [DocumentController::class, 'issueReportCards'])->middleware('throttle:20,1')->name('documents.report_cards.issue');
        Route::get('documents/report-cards/preview', [DocumentController::class, 'preview'])->middleware('throttle:30,1')->name('documents.report_cards.preview');
        Route::get('documents/report-cards/pdf', [DocumentController::class, 'groupPdf'])->middleware('throttle:10,1')->name('documents.report_cards.pdf');
        Route::get('documents/batches/{batch}/pdf', [DocumentController::class, 'batchPdf'])->middleware('throttle:10,1')->name('documents.batch_pdf');
        Route::post('documents/certificates', [DocumentController::class, 'issueCertificate'])->name('documents.certificates.issue');
        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::get('documents/{issuedDocument}/pdf', [DocumentController::class, 'pdf'])->name('documents.pdf');
        Route::post('documents/{issuedDocument}/revoke', [DocumentController::class, 'revoke'])->name('documents.revoke');
        Route::get('students/{student}/documents', [DocumentController::class, 'student'])->name('students.documents');

        Route::get('schedules/master', MasterScheduleController::class)->name('schedules.master');
        Route::post('schedules/check', [ScheduleController::class, 'check'])->name('schedules.check');
        Route::post('schedules/swap', [ScheduleController::class, 'swap'])->name('schedules.swap');
        Route::post('schedules', [ScheduleController::class, 'store'])->name('schedules.store');
        Route::put('schedules/{schedule}', [ScheduleController::class, 'update'])->name('schedules.update');
        Route::delete('schedules/{schedule}', [ScheduleController::class, 'destroy'])->name('schedules.destroy');
    });
});
