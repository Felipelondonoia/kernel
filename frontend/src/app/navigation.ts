import { FolderOpen, Library, Sparkles, Wallet, ClipboardPen, RefreshCcw, HandHeart, ChartNoAxesCombined, CalendarCheck2, ListChecks, PencilRuler, Route as RouteIcon, CalendarRange, Megaphone, MessagesSquare, FileBadge, HeartHandshake, Inbox, BookOpen, Backpack, ClipboardCheck, Presentation, BriefcaseBusiness, CalendarDays, CalendarClock, DoorOpen, GraduationCap, Grid3x3, History, LayoutDashboard, NotebookPen, ShieldCheck, Users, UsersRound, type LucideIcon, Projector } from 'lucide-react'

export interface NavItem {
  path: string
  label: string
  icon: LucideIcon
  /** Se muestra si el usuario tiene alguno de estos permisos. */
  permissions: string[]
  section: 'Principal' | 'Comunicación' | 'Académico' | 'Administración'
  /** Contador de pendientes que se muestra junto a la opción. */
  counter?: 'messages' | 'announcements'
  /** Solo para usuarios con perfil docente vinculado (la ruta usa su id). */
  teacherOnly?: boolean
}

/**
 * Solo se listan módulos YA implementados. Cada fase agrega sus entradas
 * (ver mapa de navegación completo en docs/01_ARQUITECTURA_Y_ANALISIS.md, Anexo 1).
 */
export const NAV_ITEMS: NavItem[] = [
  { path: '/dashboard', label: 'Dashboard', icon: LayoutDashboard, permissions: ['dashboard.view'], section: 'Principal' },
  { path: '/mis-clases', label: 'Mis clases', icon: Presentation, permissions: ['attendance.create'], section: 'Principal', teacherOnly: true },
  { path: '/resumen-semanal', label: 'Resumen semanal', icon: CalendarCheck2, permissions: ['portal.view'], section: 'Principal' },
  { path: '/mensajes', label: 'Mensajes', icon: MessagesSquare, permissions: ['messages.send'], section: 'Comunicación', counter: 'messages' },
  { path: '/circulares', label: 'Circulares', icon: Megaphone, permissions: ['announcements.view'], section: 'Comunicación', counter: 'announcements' },
  { path: '/agenda', label: 'Agenda', icon: CalendarRange, permissions: ['announcements.view'], section: 'Comunicación' },
  { path: '/estudiantes', label: 'Estudiantes', icon: Backpack, permissions: ['students.view', 'students.view_own'], section: 'Académico' },
  { path: '/docentes', label: 'Docentes', icon: GraduationCap, permissions: ['teachers.view'], section: 'Académico' },
  { path: '/grupos', label: 'Grupos', icon: UsersRound, permissions: ['groups.view'], section: 'Académico' },
  { path: '/horarios/general', label: 'Horario general', icon: Grid3x3, permissions: ['schedules.view'], section: 'Académico' },
  { path: '/horarios', label: 'Horarios', icon: CalendarDays, permissions: ['schedules.view'], section: 'Académico' },
  { path: '/planeacion', label: 'Planeación', icon: RouteIcon, permissions: ['planning.view', 'planning.create'], section: 'Académico' },
  { path: '/calificaciones', label: 'Calificaciones', icon: NotebookPen, permissions: ['grades.view', 'grades.create'], section: 'Académico' },
  { path: '/evaluacion', label: 'Evaluación', icon: ListChecks, permissions: ['evaluation.manage', 'evaluation.view', 'evaluation.homologate'], section: 'Académico' },
  { path: '/recursos', label: 'Recursos', icon: Library, permissions: ['resources.use'], section: 'Académico' },
  { path: '/reservas', label: 'Reservas y préstamos', icon: Projector, permissions: ['loans.book'], section: 'Académico' },
  { path: '/mis-recursos', label: 'Mis recursos', icon: FolderOpen, permissions: ['resources.view_own'], section: 'Académico' },
  { path: '/mis-actividades', label: 'Mis actividades', icon: PencilRuler, permissions: ['evaluation.submit'], section: 'Académico' },
  { path: '/asistencia', label: 'Asistencia', icon: ClipboardCheck, permissions: ['attendance.view'], section: 'Académico' },
  { path: '/convivencia', label: 'Convivencia', icon: HeartHandshake, permissions: ['coexistence.view', 'coexistence.view_own', 'coexistence.create'], section: 'Académico' },
  { path: '/convivencia/remisiones', label: 'Remisiones', icon: Inbox, permissions: ['coexistence.referrals'], section: 'Académico' },
  { path: '/inclusion', label: 'Inclusión (PIAR)', icon: HandHeart, permissions: ['inclusion.view', 'inclusion.view_own', 'inclusion.create'], section: 'Académico' },
  { path: '/analitica', label: 'Analítica', icon: ChartNoAxesCombined, permissions: ['analytics.view', 'analytics.view_own', 'analytics.alerts', 'analytics.reports'], section: 'Académico' },
  { path: '/matricula', label: 'Admisiones y matrícula', icon: ClipboardPen, permissions: ['admissions.view'], section: 'Académico' },
  { path: '/renovar-matricula', label: 'Renovar matrícula', icon: RefreshCcw, permissions: ['admissions.renew'], section: 'Principal' },
  { path: '/motor-ia', label: 'Motor de IA', icon: Sparkles, permissions: ['ai.usage'], section: 'Administración' },
  { path: '/finanzas', label: 'Finanzas y cartera', icon: Wallet, permissions: ['finance.view'], section: 'Administración' },
  { path: '/estado-de-cuenta', label: 'Estado de cuenta', icon: Wallet, permissions: ['finance.view_own'], section: 'Principal' },
  { path: '/documentos', label: 'Documentos', icon: FileBadge, permissions: ['documents.view', 'documents.issue', 'documents.comment'], section: 'Académico' },
  { path: '/aulas', label: 'Aulas y espacios', icon: DoorOpen, permissions: ['academic_structure.view'], section: 'Académico' },
  { path: '/asignaturas', label: 'Asignaturas', icon: BookOpen, permissions: ['academic_structure.view'], section: 'Académico' },
  { path: '/mi-horario', label: 'Mi horario', icon: CalendarClock, permissions: ['schedules.view_own'], section: 'Académico', teacherOnly: true },
  { path: '/mi-carga', label: 'Mi carga académica', icon: BriefcaseBusiness, permissions: ['teachers.view_own'], section: 'Académico', teacherOnly: true },
  { path: '/usuarios', label: 'Usuarios', icon: Users, permissions: ['users.view'], section: 'Administración' },
  { path: '/roles', label: 'Roles y permisos', icon: ShieldCheck, permissions: ['roles.view', 'users.assign_roles'], section: 'Administración' },
  { path: '/auditoria', label: 'Auditoría', icon: History, permissions: ['audit.view'], section: 'Administración' },
]

/** Etiquetas para migas de pan. */
export const BREADCRUMB_LABELS: Record<string, string> = {
  dashboard: 'Dashboard',
  usuarios: 'Usuarios',
  roles: 'Roles y permisos',
  nuevo: 'Nuevo',
  auditoria: 'Auditoría',
  docentes: 'Docentes',
  estudiantes: 'Estudiantes',
  importar: 'Importar',
  editar: 'Editar',
  grupos: 'Grupos',
  asignaturas: 'Asignaturas',
  'mi-carga': 'Mi carga académica',
  horarios: 'Horarios',
  general: 'Horario general',
  'mi-horario': 'Mi horario',
  aulas: 'Aulas y espacios',
  calificaciones: 'Calificaciones',
  planeacion: 'Planeación',
  actividad: 'Actividad',
  evaluacion: 'Evaluación',
  homologaciones: 'Homologaciones',
  'mis-actividades': 'Mis actividades',
  recursos: 'Recursos',
  'mis-recursos': 'Mis recursos',
  reservas: 'Reservas y préstamos',
  cortes: 'Cortes y cierre',
  solicitudes: 'Solicitudes de cambio',
  'mis-clases': 'Mis clases',
  clase: 'Clase',
  asistencia: 'Asistencia',
  convivencia: 'Convivencia',
  remisiones: 'Remisiones',
  documentos: 'Documentos',
  analitica: 'Analítica',
  inclusion: 'Inclusión (PIAR)',
  matricula: 'Admisiones y matrícula',
  aspirantes: 'Aspirantes',
  'renovar-matricula': 'Renovar matrícula',
  finanzas: 'Finanzas y cartera',
  'motor-ia': 'Motor de IA',
  'estado-de-cuenta': 'Estado de cuenta',
  mensajes: 'Mensajes',
  circulares: 'Circulares',
  nueva: 'Nueva',
  agenda: 'Agenda',
  avisos: 'Avisos',
  'resumen-semanal': 'Resumen semanal',
}
