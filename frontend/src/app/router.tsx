import { createBrowserRouter, Navigate, type RouteObject } from 'react-router'
import { AppLayout } from '@/components/layout/app-layout'
import { RedirectIfAuthenticated, RequireAuth, RequirePermission } from '@/components/common/route-guards'
import { NotFoundPage } from '@/components/common/status-pages'
import { MyTeachingLoadRedirect } from '@/features/teachers/my-teaching-load-redirect'
import { LoginPage } from '@/features/auth/login-page'

// Cada módulo se carga bajo demanda (code splitting por ruta).
const page = (loader: () => Promise<{ Component: React.ComponentType }>) => ({ lazy: loader })

export const routes: RouteObject[] = [
  // Pública: verificación de documentos por código QR (no requiere sesión).
  { path: '/verificar', ...page(async () => ({ Component: (await import('@/features/documents/verify-page')).VerifyPage })) },
  { path: '/verificar/:code', ...page(async () => ({ Component: (await import('@/features/documents/verify-page')).VerifyPage })) },
  // Pública: pre-matrícula en línea de aspirantes nuevos (sin cuenta).
  { path: '/inscripciones/:institution', ...page(async () => ({ Component: (await import('@/features/admissions/preregistration-page')).PreregistrationPage })) },
  { path: '/inscripciones/:institution/seguimiento', ...page(async () => ({ Component: (await import('@/features/admissions/tracking-page')).TrackingPage })) },
  {
    element: <RedirectIfAuthenticated />,
    children: [{ path: '/login', element: <LoginPage /> }],
  },
  {
    element: <RequireAuth />,
    children: [
      { path: '/cambiar-contrasena', ...page(async () => ({ Component: (await import('@/features/auth/change-password-page')).ChangePasswordPage })) },
      {
        element: <AppLayout />,
        children: [
          { index: true, element: <Navigate to="/dashboard" replace /> },
          { element: <RequirePermission permission="dashboard.view" />, children: [{ path: '/dashboard', ...page(async () => ({ Component: (await import('@/features/dashboard/dashboard-page')).DashboardPage })) }] },
          { element: <RequirePermission permission="users.view" />, children: [{ path: '/usuarios', ...page(async () => ({ Component: (await import('@/features/users/users-page')).UsersPage })) }] },
          {
            element: <RequirePermission permission={['roles.view', 'users.assign_roles']} />,
            children: [
              { path: '/roles', ...page(async () => ({ Component: (await import('@/features/roles/roles-page')).RolesPage })) },
              { path: '/roles/:id', ...page(async () => ({ Component: (await import('@/features/roles/role-editor-page')).RoleEditorPage })) },
            ],
          },
          {
            element: <RequirePermission permission={['students.view', 'students.view_own']} />,
            children: [
              { path: '/estudiantes', ...page(async () => ({ Component: (await import('@/features/students/students-page')).StudentsPage })) },
              { path: '/estudiantes/:id', ...page(async () => ({ Component: (await import('@/features/students/student-detail-page')).StudentDetailPage })) },
            ],
          },
          {
            element: <RequirePermission permission={['students.create', 'students.update']} />,
            children: [
              { path: '/estudiantes/nuevo', ...page(async () => ({ Component: (await import('@/features/students/student-form-page')).StudentFormPage })) },
              { path: '/estudiantes/:id/editar', ...page(async () => ({ Component: (await import('@/features/students/student-form-page')).StudentFormPage })) },
            ],
          },
          { element: <RequirePermission permission="students.import" />, children: [{ path: '/estudiantes/importar', ...page(async () => ({ Component: (await import('@/features/students/import-page')).ImportStudentsPage })) }] },
          { element: <RequirePermission permission="teachers.view" />, children: [{ path: '/docentes', ...page(async () => ({ Component: (await import('@/features/teachers/teachers-page')).TeachersPage })) }] },
          {
            element: <RequirePermission permission={['teachers.view', 'teachers.view_own']} />,
            children: [
              { path: '/docentes/:id', ...page(async () => ({ Component: (await import('@/features/teachers/teacher-detail-page')).TeacherDetailPage })) },
              { path: '/mi-carga', element: <MyTeachingLoadRedirect /> },
            ],
          },
          {
            element: <RequirePermission permission="groups.view" />,
            children: [
              { path: '/grupos', ...page(async () => ({ Component: (await import('@/features/groups/groups-page')).GroupsPage })) },
              { path: '/grupos/:id', ...page(async () => ({ Component: (await import('@/features/groups/group-detail-page')).GroupDetailPage })) },
            ],
          },
          {
            element: <RequirePermission permission={['schedules.view', 'schedules.view_own']} />,
            children: [
              { path: '/horarios', ...page(async () => ({ Component: (await import('@/features/schedules/schedules-page')).SchedulesPage })) },
              { path: '/horarios/general', ...page(async () => ({ Component: (await import('@/features/schedules/master-schedule-page')).MasterSchedulePage })) },
              { path: '/mi-horario', ...page(async () => ({ Component: (await import('@/features/schedules/schedules-page')).SchedulesPage })) },
            ],
          },
          {
            element: <RequirePermission permission={['grades.view', 'grades.create']} />,
            children: [
              { path: '/calificaciones', ...page(async () => ({ Component: (await import('@/features/grades/grades-page')).GradesPage })) },
              { path: '/calificaciones/:id', ...page(async () => ({ Component: (await import('@/features/grades/gradebook-page')).GradebookPage })) },
              { path: '/calificaciones/:id/actividad', element: <Navigate to=".." relative="path" replace /> },
              { path: '/calificaciones/:id/actividad/:assessmentId', ...page(async () => ({ Component: (await import('@/features/evaluation/activity-page')).ActivityPage })) },
            ],
          },
          {
            element: <RequirePermission permission={['inclusion.view', 'inclusion.view_own', 'inclusion.create']} />,
            children: [
              { path: '/inclusion', ...page(async () => ({ Component: (await import('@/features/inclusion/inclusion-page')).InclusionPage })) },
              { path: '/inclusion/:studentId', ...page(async () => ({ Component: (await import('@/features/inclusion/piar-page')).PiarPage })) },
            ],
          },
          {
            element: <RequirePermission permission="admissions.view" />,
            children: [
              { path: '/matricula', ...page(async () => ({ Component: (await import('@/features/admissions/admissions-page')).AdmissionsPage })) },
              { path: '/matricula/aspirantes/:applicantId', ...page(async () => ({ Component: (await import('@/features/admissions/applicant-page')).ApplicantPage })) },
            ],
          },
          {
            element: <RequirePermission permission="finance.view" />,
            children: [
              { path: '/finanzas', ...page(async () => ({ Component: (await import('@/features/finance/finance-page')).FinancePage })) },
              { path: '/finanzas/estudiantes', element: <Navigate to="/finanzas?vista=cartera" replace /> },
              { path: '/finanzas/estudiantes/:studentId', ...page(async () => ({ Component: (await import('@/features/finance/account-page')).AccountPage })) },
            ],
          },
          { element: <RequirePermission permission="ai.usage" />, children: [{ path: '/motor-ia', ...page(async () => ({ Component: (await import('@/features/ai/ai-page')).AiPage })) }] },
          { element: <RequirePermission permission="finance.view_own" />, children: [{ path: '/estado-de-cuenta', ...page(async () => ({ Component: (await import('@/features/finance/family-page')).FamilyAccountPage })) }] },
          { element: <RequirePermission permission="admissions.renew" />, children: [{ path: '/renovar-matricula', ...page(async () => ({ Component: (await import('@/features/admissions/family-renewal-page')).FamilyRenewalPage })) }] },
          {
            element: <RequirePermission permission={['analytics.view', 'analytics.view_own', 'analytics.alerts', 'analytics.reports']} />,
            children: [{ path: '/analitica', ...page(async () => ({ Component: (await import('@/features/analytics/analytics-page')).AnalyticsPage })) }],
          },
          {
            element: <RequirePermission permission={['evaluation.manage', 'evaluation.view', 'evaluation.homologate']} />,
            children: [
              { path: '/evaluacion', ...page(async () => ({ Component: (await import('@/features/evaluation/evaluation-page')).EvaluationPage })) },
              { path: '/evaluacion/homologaciones', element: <Navigate to="/evaluacion?vista=homologaciones" replace /> },
              { path: '/evaluacion/homologaciones/:studentId', ...page(async () => ({ Component: (await import('@/features/evaluation/homologation-page')).HomologationPage })) },
            ],
          },
          {
            element: <RequirePermission permission={['resources.use']} />,
            children: [
              { path: '/recursos', ...page(async () => ({ Component: (await import('@/features/resources/resources-page')).ResourcesPage })) },
              { path: '/recursos/:id', ...page(async () => ({ Component: (await import('@/features/resources/resource-page')).ResourcePage })) },
            ],
          },
          {
            element: <RequirePermission permission={['loans.book']} />,
            children: [
              { path: '/reservas', ...page(async () => ({ Component: (await import('@/features/loans/loans-page')).LoansPage })) },
            ],
          },
          {
            element: <RequirePermission permission={['resources.view_own']} />,
            children: [
              { path: '/mis-recursos', ...page(async () => ({ Component: (await import('@/features/resources/my-resources-page')).MyResourcesPage })) },
            ],
          },
          {
            element: <RequirePermission permission={['evaluation.submit']} />,
            children: [
              { path: '/mis-actividades', ...page(async () => ({ Component: (await import('@/features/evaluation/my-activities-page')).MyActivitiesPage })) },
              { path: '/mis-actividades/:id', ...page(async () => ({ Component: (await import('@/features/evaluation/my-activity-page')).MyActivityPage })) },
            ],
          },
          {
            element: <RequirePermission permission={['planning.view', 'planning.create']} />,
            children: [
              { path: '/planeacion', ...page(async () => ({ Component: (await import('@/features/planning/planning-page')).PlanningPage })) },
              { path: '/planeacion/:offeringId', element: <Navigate to="/planeacion" replace /> },
              { path: '/planeacion/:offeringId/:periodId', ...page(async () => ({ Component: (await import('@/features/planning/plan-page')).PlanPage })) },
            ],
          },
          { element: <RequirePermission permission={['grades.close', 'academic_structure.update']} />, children: [{ path: '/calificaciones/cortes', ...page(async () => ({ Component: (await import('@/features/grades/grading-periods-page')).GradingPeriodsPage })) }] },
          { element: <RequirePermission permission={['grades.approve', 'grades.create']} />, children: [{ path: '/calificaciones/solicitudes', ...page(async () => ({ Component: (await import('@/features/grades/change-requests-page')).ChangeRequestsPage })) }] },
          {
            element: <RequirePermission permission={['attendance.create', 'attendance.view']} />,
            children: [
              { path: '/mis-clases', ...page(async () => ({ Component: (await import('@/features/classes/my-day-page')).MyDayPage })) },
              { path: '/mis-clases/clase', element: <Navigate to="/mis-clases" replace /> },
              { path: '/mis-clases/clase/:id', ...page(async () => ({ Component: (await import('@/features/classes/class-session-page')).ClassSessionPage })) },
            ],
          },
          { element: <RequirePermission permission="attendance.view" />, children: [{ path: '/asistencia', ...page(async () => ({ Component: (await import('@/features/classes/attendance-overview-page')).AttendanceOverviewPage })) }] },
          {
            element: <RequirePermission permission={['coexistence.view', 'coexistence.view_own', 'coexistence.create']} />,
            children: [
              { path: '/convivencia', ...page(async () => ({ Component: (await import('@/features/coexistence/cases-page')).CasesPage })) },
              { path: '/convivencia/:id', ...page(async () => ({ Component: (await import('@/features/coexistence/case-detail-page')).CaseDetailPage })) },
            ],
          },
          { element: <RequirePermission permission="coexistence.create" />, children: [{ path: '/convivencia/nuevo', ...page(async () => ({ Component: (await import('@/features/coexistence/new-case-page')).NewCasePage })) }] },
          { element: <RequirePermission permission="coexistence.referrals" />, children: [{ path: '/convivencia/remisiones', ...page(async () => ({ Component: (await import('@/features/coexistence/referrals-page')).ReferralsPage })) }] },
          { path: '/avisos', ...page(async () => ({ Component: (await import('@/features/communication/notifications-page')).NotificationsPage })) },
          { element: <RequirePermission permission="portal.view" />, children: [{ path: '/resumen-semanal', ...page(async () => ({ Component: (await import('@/features/communication/weekly-summary-page')).WeeklySummaryPage })) }] },
          { element: <RequirePermission permission="messages.send" />, children: [{ path: '/mensajes', ...page(async () => ({ Component: (await import('@/features/communication/messages-page')).MessagesPage })) }] },
          {
            element: <RequirePermission permission="announcements.view" />,
            children: [
              { path: '/circulares', ...page(async () => ({ Component: (await import('@/features/communication/announcements-page')).AnnouncementsPage })) },
              { path: '/circulares/:id', ...page(async () => ({ Component: (await import('@/features/communication/announcement-detail-page')).AnnouncementDetailPage })) },
              { path: '/agenda', ...page(async () => ({ Component: (await import('@/features/communication/agenda-page')).AgendaPage })) },
            ],
          },
          { element: <RequirePermission permission={['announcements.create', 'announcements.create_own']} />, children: [{ path: '/circulares/nueva', ...page(async () => ({ Component: (await import('@/features/communication/announcement-form-page')).AnnouncementFormPage })) }] },
          { element: <RequirePermission permission={['documents.view', 'documents.issue', 'documents.comment']} />, children: [{ path: '/documentos', ...page(async () => ({ Component: (await import('@/features/documents/documents-page')).DocumentsPage })) }] },
          { element: <RequirePermission permission="academic_structure.view" />, children: [{ path: '/aulas', ...page(async () => ({ Component: (await import('@/features/classrooms/classrooms-page')).ClassroomsPage })) }] },
          { element: <RequirePermission permission="academic_structure.view" />, children: [{ path: '/asignaturas', ...page(async () => ({ Component: (await import('@/features/subjects/subjects-page')).SubjectsPage })) }] },
          { element: <RequirePermission permission="audit.view" />, children: [{ path: '/auditoria', ...page(async () => ({ Component: (await import('@/features/audit/audit-page')).AuditPage })) }] },
          { path: '*', element: <NotFoundPage /> },
        ],
      },
    ],
  },
]

export const router = createBrowserRouter(routes)
