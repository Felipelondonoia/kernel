<?php

namespace App\Support;

use App\Enums\RoleName;

/**
 * Catálogo único de permisos del sistema y asignación base por rol.
 *
 * Convención: `modulo.accion`. Acciones: view, view_own, create, update, delete,
 * approve, export, close, más acciones específicas cuando el dominio lo exige.
 * Los permisos de módulos aún no implementados existen desde la Fase 1 para que la
 * matriz de roles sea estable; las rutas que los usan se agregan en su fase.
 */
final class PermissionCatalog
{
    /** @var array<string, array{label: string, actions: array<string, string>}> */
    public const MODULES = [
        'dashboard' => ['label' => 'Dashboard', 'actions' => [
            'view' => 'Ver el dashboard',
            'view_institutional' => 'Ver indicadores institucionales',
        ]],
        'users' => ['label' => 'Usuarios', 'actions' => [
            'view' => 'Consultar usuarios',
            'create' => 'Crear usuarios',
            'update' => 'Editar usuarios',
            'delete' => 'Activar o desactivar usuarios',
            'export' => 'Exportar usuarios',
            'assign_roles' => 'Asignar roles a usuarios',
            'assign_permissions' => 'Otorgar permisos individuales',
        ]],
        'roles' => ['label' => 'Roles y permisos', 'actions' => [
            'view' => 'Consultar roles',
            'create' => 'Crear roles',
            'update' => 'Editar roles y sus permisos',
            'delete' => 'Activar o desactivar roles',
        ]],
        'audit' => ['label' => 'Auditoría', 'actions' => [
            'view' => 'Consultar bitácora',
            'export' => 'Exportar bitácora',
        ]],
        'settings' => ['label' => 'Configuración institucional', 'actions' => [
            'view' => 'Consultar configuración',
            'update' => 'Modificar configuración',
        ]],
        'academic_structure' => ['label' => 'Estructura académica y asignaturas', 'actions' => [
            'view' => 'Consultar estructura y asignaturas', 'create' => 'Crear', 'update' => 'Editar', 'delete' => 'Inactivar',
        ]],
        'students' => ['label' => 'Estudiantes', 'actions' => [
            'view' => 'Consultar estudiantes', 'view_own' => 'Consultar propios o vinculados',
            'create' => 'Registrar', 'update' => 'Editar', 'delete' => 'Inactivar',
            'import' => 'Importar desde Excel', 'export' => 'Exportar',
            'view_sensitive' => 'Ver datos de salud y contexto socioeconómico',
        ]],
        'teachers' => ['label' => 'Docentes', 'actions' => [
            'view' => 'Consultar docentes', 'view_own' => 'Consultar perfil propio',
            'create' => 'Registrar', 'update' => 'Editar', 'delete' => 'Inactivar', 'export' => 'Exportar',
        ]],
        'groups' => ['label' => 'Grupos', 'actions' => [
            'view' => 'Consultar grupos', 'create' => 'Crear', 'update' => 'Editar', 'delete' => 'Inactivar',
        ]],
        'teaching_assignments' => ['label' => 'Asignación docente', 'actions' => [
            'view' => 'Consultar asignaciones de docentes a asignaturas y grupos',
            'manage' => 'Asignar, cambiar o retirar docentes de asignaturas y grupos',
        ]],
        'enrollments' => ['label' => 'Matrículas', 'actions' => [
            'view' => 'Consultar matrículas', 'view_own' => 'Consultar propias o vinculadas',
            'create' => 'Matricular', 'update' => 'Cambios de grupo, retiros y reintegros',
            'delete' => 'Anular matrícula', 'export' => 'Exportar',
        ]],
        'schedules' => ['label' => 'Programación académica', 'actions' => [
            'view' => 'Consultar programación', 'view_own' => 'Consultar horario propio',
            'create' => 'Programar', 'update' => 'Modificar o reprogramar', 'delete' => 'Cancelar',
            'override' => 'Autorizar excepciones de conflicto', 'export' => 'Exportar',
        ]],
        'attendance' => ['label' => 'Asistencia de estudiantes', 'actions' => [
            'view' => 'Consultar asistencia', 'view_own' => 'Consultar asistencia propia o vinculada',
            'create' => 'Registrar asistencia de sus sesiones', 'correct' => 'Corregir asistencia registrada',
            'export' => 'Exportar',
        ]],
        'teacher_attendance' => ['label' => 'Asistencia docente', 'actions' => [
            'view' => 'Consultar ejecución docente', 'view_own' => 'Consultar ejecución propia',
            'create' => 'Registrar clase realizada', 'update' => 'Gestionar novedades y sustituciones',
            'export' => 'Exportar',
        ]],
        'grades' => ['label' => 'Calificaciones', 'actions' => [
            'view' => 'Consultar calificaciones', 'view_own' => 'Consultar calificaciones publicadas propias',
            'create' => 'Registrar notas de sus asignaciones', 'approve' => 'Aprobar cambios extraordinarios',
            'close' => 'Cerrar cortes y periodos', 'publish' => 'Publicar calificaciones', 'export' => 'Exportar',
        ]],
        'activities' => ['label' => 'Actividades', 'actions' => [
            'view' => 'Consultar actividades', 'view_own' => 'Consultar actividades propias',
            'create' => 'Crear actividades', 'update' => 'Editar', 'delete' => 'Archivar',
        ]],
        'leave_requests' => ['label' => 'Permisos y justificaciones', 'actions' => [
            'view' => 'Consultar solicitudes', 'view_own' => 'Consultar solicitudes propias',
            'create' => 'Presentar solicitudes', 'approve' => 'Aprobar o rechazar', 'export' => 'Exportar',
        ]],
        'followups' => ['label' => 'Seguimiento académico', 'actions' => [
            'view' => 'Consultar seguimiento', 'view_own' => 'Consultar seguimiento propio o vinculado',
            'create' => 'Registrar seguimiento', 'update' => 'Editar seguimiento',
            'view_confidential' => 'Ver registros confidenciales',
        ]],
        'coexistence' => ['label' => 'Convivencia escolar', 'actions' => [
            'view' => 'Consultar casos de convivencia', 'view_own' => 'Consultar casos que reportó o de sus hijos',
            'create' => 'Reportar situaciones y abrir casos',
            'manage' => 'Gestionar la ruta, citaciones, compromisos, remisiones y cierre de casos',
            'referrals' => 'Atender remisiones a orientación',
        ]],
        'documents' => ['label' => 'Documentos y certificados', 'actions' => [
            'view' => 'Consultar el registro de documentos emitidos', 'view_own' => 'Descargar documentos propios o de sus hijos',
            'issue' => 'Emitir boletines, certificados y constancias', 'revoke' => 'Anular documentos emitidos',
            'comment' => 'Escribir observaciones de boletín (director de grupo)',
        ]],
        'announcements' => ['label' => 'Circulares y agenda', 'actions' => [
            'view' => 'Ver circulares y agenda', 'create' => 'Publicar circulares y eventos para toda la institución',
            'create_own' => 'Publicar circulares y eventos para sus grupos',
            'update' => 'Ver la lectura y retirar circulares y eventos de otros autores',
        ]],
        'messages' => ['label' => 'Mensajes', 'actions' => [
            'send' => 'Enviar y recibir mensajes entre familias e institución',
            'contact_any' => 'Escribir a las familias de cualquier estudiante',
        ]],
        'planning' => ['label' => 'Planeación', 'actions' => [
            'view' => 'Consultar todas las planeaciones y su avance',
            'create' => 'Planear las asignaturas que tiene asignadas',
            'review' => 'Aprobar o devolver planeaciones',
        ]],
        'evaluation' => ['label' => 'Evaluación', 'actions' => [
            'manage' => 'Rúbricas, pruebas, entregas y recuperaciones de sus asignaturas',
            'view' => 'Consultar recuperaciones y homologaciones de todo el colegio',
            'homologate' => 'Registrar notas homologadas de estudiantes trasladados',
            'submit' => 'Entregar trabajos y presentar pruebas en línea',
        ]],
        'analytics' => ['label' => 'Analítica', 'actions' => [
            'view' => 'Tableros y alertas de todo el colegio',
            'view_own' => 'Tableros y alertas de sus grupos y asignaturas',
            'alerts' => 'Consultar el semáforo de riesgo de todo el colegio',
            'followup' => 'Registrar el seguimiento de las alertas',
            'configure' => 'Configurar las reglas del semáforo y de promoción',
            'reports' => 'Consolidados de comisión y reportes estadísticos (DANE), con descarga',
        ]],
        'inclusion' => ['label' => 'Inclusión (PIAR)', 'actions' => [
            'view' => 'Consultar los PIAR de todo el colegio, con el diagnóstico',
            'view_own' => 'Consultar los PIAR de sus estudiantes o de sus hijos',
            'create' => 'Escribir el diagnóstico y generar el PIAR',
            'review' => 'Aprobar o devolver los PIAR',
            'acknowledge' => 'Confirmar como familia el acta de acuerdo',
        ]],
        'finance' => ['label' => 'Finanzas y cartera', 'actions' => [
            'view' => 'Consultar estados de cuenta, pagos y cartera',
            'manage' => 'Configurar conceptos, tarifas, servicios, descuentos y becas',
            'collect' => 'Registrar pagos, conciliar extractos, acuerdos de pago y paz y salvo',
            'void' => 'Anular pagos y cobros',
            'reports' => 'Informes de cartera y recaudo y exportación contable',
            'view_own' => 'Ver el estado de cuenta de sus hijos',
        ]],
        'admissions' => ['label' => 'Admisiones y matrícula', 'actions' => [
            'view' => 'Consultar aspirantes, renovaciones y cupos',
            'manage' => 'Enviar enlaces de inscripción, revisar documentos, agendar citas, verificar pagos y matricular renovaciones',
            'interview' => 'Registrar el test de la entrevista con psicología',
            'decide' => 'Validar y fijar compromisos, cambiar el estado del aspirante, matricularlo y resolver la promoción pendiente',
            'setup' => 'Preparar el año siguiente, requisitos y apertura de inscripciones',
            'renew' => 'Confirmar como familia la renovación de matrícula',
        ]],
        'resources' => ['label' => 'Recursos', 'actions' => [
            'use' => 'Biblioteca y banco de preguntas: consultar, aportar, calificar y usar en clases y planeación',
            'curate' => 'Destacar o retirar recursos y preguntas de la institución',
            'view_own' => 'Ver los recursos que sus docentes publican para su grupo',
        ]],
        'loans' => ['label' => 'Reservas y préstamos', 'actions' => [
            'book' => 'Reservar salas especializadas y equipos (video beam, portátiles…) y ver la agenda',
            'manage' => 'Administrar el inventario, entregar y recibir equipos y cancelar cualquier reserva',
        ]],
        'ai' => ['label' => 'Motor de IA', 'actions' => [
            'use' => 'Generar borradores con IA (siempre con revisión humana)',
            'usage' => 'Consultar el registro de generaciones y su costo',
            'manage' => 'Activar la IA, sus funciones y el presupuesto mensual',
        ]],
        'reports' => ['label' => 'Reportes', 'actions' => [
            'view' => 'Consultar reportes', 'export' => 'Descargar reportes',
        ]],
        'portal' => ['label' => 'Portal estudiante / acudiente', 'actions' => [
            'view' => 'Acceder al portal',
        ]],
    ];

    /** @return list<array{name: string, module: string, action: string, description: string}> */
    public static function all(): array
    {
        $out = [];
        foreach (self::MODULES as $module => $def) {
            foreach ($def['actions'] as $action => $description) {
                $out[] = ['name' => "{$module}.{$action}", 'module' => $module, 'action' => $action, 'description' => $description];
            }
        }

        return $out;
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_column(self::all(), 'name');
    }

    /**
     * Permisos base por rol. `*` = todos los permisos del catálogo.
     *
     * @return array<string, list<string>>
     */
    public static function roleMatrix(): array
    {
        $readAcademic = [
            'academic_structure.view', 'students.view', 'teachers.view', 'groups.view', 'teaching_assignments.view',
            'enrollments.view', 'schedules.view', 'attendance.view', 'teacher_attendance.view', 'grades.view', 'activities.view',
            'leave_requests.view', 'followups.view', 'announcements.view', 'reports.view', 'reports.export',
        ];

        return [
            RoleName::SuperAdmin->value => ['*'],

            RoleName::InstitutionAdmin->value => array_merge(
                self::except(['roles.create', 'roles.update', 'roles.delete', 'audit.export', 'followups.view_confidential']),
            ),

            RoleName::Rector->value => array_merge($readAcademic, [
                'dashboard.view', 'dashboard.view_institutional', 'users.view', 'audit.view',
                'followups.view_confidential', 'students.view_sensitive', 'announcements.create', 'announcements.update',
                'messages.send', 'messages.contact_any',
                'coexistence.view', 'documents.view', 'documents.issue', 'documents.revoke', 'planning.view', 'planning.review', 'evaluation.view',
                'analytics.view', 'analytics.alerts', 'analytics.reports', 'inclusion.view',
                'admissions.view', 'admissions.decide', 'admissions.setup', 'finance.view', 'finance.reports', 'ai.use', 'ai.usage', 'resources.use', 'resources.curate', 'loans.book',
                'students.export', 'teachers.export', 'enrollments.export', 'attendance.export', 'grades.export',
            ]),

            RoleName::AcademicCoordinator->value => array_merge($readAcademic, [
                'dashboard.view', 'dashboard.view_institutional',
                'teaching_assignments.manage',
                'schedules.create', 'schedules.update', 'schedules.delete', 'schedules.override', 'schedules.export',
                'attendance.correct', 'attendance.export',
                'teacher_attendance.create', 'teacher_attendance.update', 'teacher_attendance.export',
                'grades.approve', 'grades.close', 'grades.publish', 'grades.export',
                'leave_requests.approve', 'leave_requests.export',
                'followups.create', 'followups.update', 'followups.view_confidential', 'students.view_sensitive',
                'announcements.create', 'announcements.update', 'messages.send', 'messages.contact_any',
                'coexistence.view', 'coexistence.create', 'coexistence.manage',
                'documents.view', 'documents.issue', 'documents.comment', 'planning.view', 'planning.review', 'evaluation.view', 'evaluation.homologate',
                'analytics.view', 'analytics.alerts', 'analytics.followup', 'analytics.configure', 'analytics.reports', 'inclusion.view', 'inclusion.create', 'inclusion.review',
                'admissions.view', 'admissions.manage', 'admissions.decide', 'admissions.setup', 'ai.use', 'ai.usage', 'resources.use', 'resources.curate', 'loans.book', 'loans.manage',
            ]),

            RoleName::AcademicSecretary->value => [
                'dashboard.view', 'dashboard.view_institutional', 'users.view', 'academic_structure.view',
                'students.view', 'students.create', 'students.update', 'students.delete', 'students.import', 'students.export', 'students.view_sensitive',
                'teachers.view', 'groups.view', 'teaching_assignments.view',
                'enrollments.view', 'enrollments.create', 'enrollments.update', 'enrollments.delete', 'enrollments.export',
                'schedules.view', 'attendance.view', 'grades.view', 'leave_requests.view',
                'announcements.view', 'announcements.create', 'reports.view', 'reports.export',
                'documents.view', 'documents.issue', 'messages.send', 'messages.contact_any', 'evaluation.view', 'evaluation.homologate', 'analytics.reports',
                'admissions.view', 'admissions.manage', 'finance.view', 'loans.book',
            ],

            RoleName::Teacher->value => [
                'dashboard.view', 'students.view_own', 'teachers.view_own', 'schedules.view_own',
                'attendance.view_own', 'attendance.create', 'teacher_attendance.view_own', 'teacher_attendance.create',
                'grades.view_own', 'grades.create', 'activities.view_own', 'activities.create', 'activities.update',
                'activities.delete', 'leave_requests.view_own', 'leave_requests.create',
                'followups.view_own', 'followups.create', 'announcements.view', 'reports.view',
                'coexistence.view_own', 'coexistence.create', 'documents.comment',
                'announcements.create_own', 'messages.send', 'planning.create', 'evaluation.manage', 'analytics.view_own', 'analytics.followup', 'inclusion.view_own', 'inclusion.create', 'ai.use', 'resources.use', 'loans.book',
            ],

            RoleName::Student->value => [
                'dashboard.view', 'portal.view', 'students.view_own', 'enrollments.view_own', 'schedules.view_own',
                'attendance.view_own', 'grades.view_own', 'activities.view_own',
                'leave_requests.view_own', 'leave_requests.create', 'announcements.view', 'documents.view_own', 'evaluation.submit', 'resources.view_own',
            ],

            RoleName::Guardian->value => [
                'dashboard.view', 'portal.view', 'students.view_own', 'enrollments.view_own', 'schedules.view_own',
                'attendance.view_own', 'grades.view_own', 'activities.view_own', 'followups.view_own',
                'leave_requests.view_own', 'leave_requests.create', 'announcements.view', 'coexistence.view_own',
                'documents.view_own', 'messages.send', 'inclusion.view_own', 'inclusion.acknowledge', 'admissions.renew', 'finance.view_own',
            ],

            RoleName::SchoolCounselor->value => [
                'dashboard.view', 'students.view', 'students.view_sensitive', 'enrollments.view', 'groups.view',
                'attendance.view', 'followups.view', 'followups.create', 'followups.view_confidential', 'announcements.view',
                'coexistence.view', 'coexistence.create', 'coexistence.manage', 'coexistence.referrals',
                'messages.send', 'messages.contact_any', 'analytics.alerts', 'analytics.followup', 'inclusion.view', 'inclusion.create', 'inclusion.review',
                'admissions.view', 'admissions.interview', 'ai.use', 'loans.book',
            ],

            RoleName::Treasurer->value => [
                'dashboard.view', 'students.view', 'enrollments.view', 'groups.view', 'academic_structure.view', 'announcements.view', 'messages.send', 'messages.contact_any',
                'finance.view', 'finance.manage', 'finance.collect', 'finance.void', 'finance.reports', 'documents.view', 'admissions.view',
            ],

            RoleName::AdministrativeStaff->value => [
                'dashboard.view', 'announcements.view', 'leave_requests.view_own', 'leave_requests.create', 'loans.book', 'loans.manage',
            ],
        ];
    }

    /** @param list<string> $excluded @return list<string> */
    private static function except(array $excluded): array
    {
        return array_values(array_diff(self::names(), $excluded));
    }
}
