# Kernel Aula — Diccionario de datos (MySQL 8, InnoDB, utf8mb4_unicode_ci)

Convenciones comunes (no se repiten en cada tabla):

- `id BIGINT UNSIGNED PK AUTO_INCREMENT`.
- `created_at`, `updated_at TIMESTAMP NULL` en todas las tablas salvo indicación.
- `deleted_at TIMESTAMP NULL` (**SD** = soft delete) donde se indica.
- Políticas FK: **R** = `ON DELETE RESTRICT`, **C** = `CASCADE`, **N** = `SET NULL`.
- Estados en `VARCHAR(30)` respaldados por Enums PHP (`app/Enums`).
- Fase indica cuándo se crea la migración. Fase 1 está implementada.

---

## 1. Institución y estructura

### institutions (Fase 1)
Propósito: institución educativa (soporte multi-institución futuro).
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| code | VARCHAR(30) | no | UNIQUE |
| name | VARCHAR(200) | no | |
| legal_id | VARCHAR(30) | sí | NIT / código DANE |
| institution_type | VARCHAR(30) | no | `school`, `higher_education`, `other` |
| email, phone, address, city | VARCHAR | sí | |
| logo_path | VARCHAR(255) | sí | almacenamiento privado/público |
| primary_color, secondary_color | CHAR(7) | sí | `#RRGGBB` |
| timezone | VARCHAR(50) | no | default `America/Bogota` |
| is_active | BOOLEAN | no | default 1 |
Índices: UNIQUE(code). Relaciones: 1:N campuses, academic_years, programs, users, people. Eliminación: SD; R desde todas las hijas.

### campuses — sedes (Fase 1)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| institution_id | FK institutions | no | R |
| code | VARCHAR(30) | no | |
| name | VARCHAR(150) | no | |
| address, city, phone | VARCHAR | sí | |
| is_main | BOOLEAN | no | default 0 |
| is_active | BOOLEAN | no | default 1 |
Índices: UNIQUE(institution_id, code). Eliminación: SD.

### shifts — jornadas (Fase 2)
institution_id FK R · code VARCHAR(30) · name VARCHAR(80) (mañana, tarde, noche, única, sabatina) · start_time TIME NULL · end_time TIME NULL · is_active. UNIQUE(institution_id, code). CHECK(end_time > start_time).

### modalities (Fase 2)
institution_id FK R · code · name (presencial, virtual, a distancia, dual) · is_active. UNIQUE(institution_id, code).

### classrooms — aulas/espacios (Fase 2)
campus_id FK R · code VARCHAR(30) · name VARCHAR(100) · classroom_type VARCHAR(30) (aula, laboratorio, sala, cancha, virtual) · capacity SMALLINT UNSIGNED · is_active · SD. UNIQUE(campus_id, code). INDEX(campus_id, is_active). CHECK(capacity > 0).

### academic_years (Fase 2)
institution_id FK R · name VARCHAR(50) · starts_on DATE · ends_on DATE · status (`planning`,`open`,`closed`). UNIQUE(institution_id, name). CHECK(ends_on > starts_on). Eliminación: R si tiene periodos.

### academic_periods (Fase 2)
Propósito: semestre/trimestre/bimestre/etc. configurable.
academic_year_id FK R · name VARCHAR(80) · period_type VARCHAR(30) (`semester`,`trimester`,`bimester`,`quarter`,`annual`,`custom`) · sequence TINYINT · starts_on, ends_on DATE · enrollment_starts_on, enrollment_ends_on DATE NULL · status (`planning`,`enrollment`,`in_progress`,`grading`,`closed`) · closed_at TIMESTAMP NULL · closed_by FK users N.
UNIQUE(academic_year_id, sequence). INDEX(status). CHECK(ends_on > starts_on). Regla de servicio: dentro del año y sin solapamiento. Eliminación: R (matrículas, ofertas).

### programs — programas/niveles educativos (Fase 2)
institution_id FK R · code VARCHAR(30) · name VARCHAR(150) · program_type (`basic_primary`,`basic_secondary`,`middle`,`technical`,`technological`,`undergraduate`,`postgraduate`,`other`) · modality_id FK N · duration_levels TINYINT · total_credits SMALLINT NULL · is_active · SD. UNIQUE(institution_id, code).

### academic_levels — grados/semestres (Fase 2)
program_id FK R · code VARCHAR(30) · name VARCHAR(80) (p. ej. “Sexto”, “Semestre 3”) · sequence TINYINT · is_active. UNIQUE(program_id, sequence), UNIQUE(program_id, code).

### knowledge_areas — áreas de formación (Fase 2)
institution_id FK R · code · name · is_active. UNIQUE(institution_id, code).

### subjects — asignaturas (Fase 2)
institution_id FK R · knowledge_area_id FK N · code VARCHAR(30) · name VARCHAR(150) · description TEXT NULL · default_weekly_hours DECIMAL(4,1) · default_credits TINYINT NULL · is_active · SD. UNIQUE(institution_id, code). FULLTEXT(name) opcional.

### curriculum_subjects — plan de estudios (Fase 2)
academic_level_id FK R · subject_id FK R · weekly_hours DECIMAL(4,1) · credits TINYINT NULL · is_mandatory BOOLEAN · valid_from_year_id FK academic_years N. UNIQUE(academic_level_id, subject_id). CHECK(weekly_hours > 0).

### academic_groups — grupos (Fase 2)
academic_period_id FK R · academic_level_id FK R · campus_id FK R · shift_id FK R · code VARCHAR(30) (p. ej. “6A”) · name VARCHAR(80) · capacity SMALLINT UNSIGNED · homeroom_teacher_id FK teachers N · classroom_id FK N · is_active · SD.
UNIQUE(academic_period_id, campus_id, code). INDEX(academic_level_id), INDEX(shift_id). CHECK(capacity > 0).

### institution_settings (Fase 1)
Propósito: parámetros clave-valor tipados (umbral de ausentismo, decimales, reglas de justificación, retención…).
institution_id FK C · key VARCHAR(100) · value JSON · description VARCHAR(255) NULL · updated_by FK users N. UNIQUE(institution_id, key).

---

## 2. Personas y seguridad

### people — identidad (Fase 1)
Propósito: datos personales únicos de cualquier persona (estudiante, docente, acudiente, administrativo).
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| institution_id | FK institutions | no | R |
| document_type | VARCHAR(10) | no | `CC`,`TI`,`RC`,`CE`,`PA`,`PPT`,`NIT` |
| document_number | VARCHAR(30) | no | |
| first_name, middle_name, last_name, second_last_name | VARCHAR(80) | 2 sí | |
| birth_date | DATE | sí | determina si es menor de edad |
| sex | VARCHAR(20) | sí | |
| email | VARCHAR(150) | sí | personal |
| phone, mobile | VARCHAR(30) | sí | |
| address, city | VARCHAR(200) | sí | |
| photo_path | VARCHAR(255) | sí | disco privado |
| emergency_contact_name, emergency_contact_phone | VARCHAR | sí | |
SD. Índices: UNIQUE(institution_id, document_type, document_number); INDEX(last_name, first_name). Eliminación: SD; anonimización por política de retención (Ley 1581).

### users — cuenta de acceso (Fase 1)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| institution_id | FK institutions | sí | N (superadmin técnico puede no tener) |
| person_id | FK people | sí | UNIQUE, N |
| name | VARCHAR(150) | no | nombre visible |
| email | VARCHAR(150) | no | UNIQUE, login |
| password | VARCHAR(255) | no | bcrypt/argon2 |
| is_active | BOOLEAN | no | default 1 |
| must_change_password | BOOLEAN | no | default 0 |
| last_login_at | TIMESTAMP | sí | |
| last_login_ip | VARCHAR(45) | sí | |
| email_verified_at, remember_token | | sí | estándar Laravel |
SD. Índices: UNIQUE(email), UNIQUE(person_id), INDEX(institution_id, is_active).

### roles, permissions, model_has_roles, model_has_permissions, role_has_permissions (Fase 1, Spatie)
Estructura estándar Spatie (`name`, `guard_name`, UNIQUE(name, guard_name)). Columnas añadidas a `roles`: `display_name VARCHAR(100)`, `description VARCHAR(255) NULL`, `is_system BOOLEAN` (roles base no eliminables ni renombrables), `is_active BOOLEAN`. Añadidas a `permissions`: `module VARCHAR(50)`, `action VARCHAR(30)`, `description VARCHAR(255)`. Pivotes con C (son relación pura) y auditoría propia en `audit_logs`.

### user_scopes — alcance de datos (Fase 2)
user_id FK C · scope_type VARCHAR(30) (`campus`,`program`,`academic_group`,`academic_period`) · scope_id BIGINT. UNIQUE(user_id, scope_type, scope_id). Policies limitan consultas a estos alcances cuando el rol lo requiere (p. ej. coordinador de sede).

### login_attempts (Fase 1)
email VARCHAR(150) · user_id FK N · ip_address VARCHAR(45) · user_agent VARCHAR(255) · successful BOOLEAN · failure_reason VARCHAR(50) NULL (`invalid_credentials`,`inactive`,`throttled`) · created_at. INDEX(email, created_at), INDEX(ip_address, created_at). Sin updated_at. Retención: 180 días (comando programado).

### personal_access_tokens (Fase 1, Sanctum)
Estándar. Un token por dispositivo móvil (`name` = device_name), `expires_at` configurado.

### teachers (Fase 2)
person_id FK R UNIQUE · institution_id FK R · employee_code VARCHAR(30) · hire_date DATE · contract_type VARCHAR(30) (`full_time`,`part_time`,`hourly`,`contractor`) · specialty VARCHAR(150) · education_level VARCHAR(50) · max_weekly_hours DECIMAL(4,1) NULL · main_campus_id FK campuses N · status (`active`,`inactive`,`on_leave`,`retired`) · SD. UNIQUE(institution_id, employee_code). INDEX(status).

### teacher_education (Fase 2)
teacher_id FK C · degree_title VARCHAR(200) · institution_name VARCHAR(200) · level VARCHAR(50) · graduated_on DATE NULL.

### teacher_subjects — idoneidad (Fase 2)
teacher_id FK C · subject_id FK R. UNIQUE(teacher_id, subject_id).

### teacher_availabilities (Fase 3)
teacher_id FK C · weekday TINYINT (1=lunes … 7=domingo) · start_time TIME · end_time TIME · academic_period_id FK N (NULL = general). INDEX(teacher_id, weekday). CHECK(end_time > start_time), CHECK(weekday BETWEEN 1 AND 7).

### students (Fase 2)
person_id FK R UNIQUE · institution_id FK R · student_code VARCHAR(30) · admission_date DATE · current_program_id FK N · current_level_id FK N · status (`applicant`,`active`,`inactive`,`withdrawn`,`graduated`,`transferred`) · health_notes TEXT NULL (cifrado en reposo, cast `encrypted`) · SD.
UNIQUE(institution_id, student_code). INDEX(status). *current_* es caché derivada; la verdad está en `enrollments`.

### guardians (Fase 2)
person_id FK R UNIQUE · occupation VARCHAR(100) NULL · SD.

### student_guardians (Fase 2)
student_id FK C · guardian_id FK C · relationship VARCHAR(30) (`mother`,`father`,`legal_guardian`,`other`) · is_primary BOOLEAN · can_view_academic BOOLEAN default 1 · can_submit_justifications BOOLEAN default 1 · authorized_at TIMESTAMP NULL. UNIQUE(student_id, guardian_id).

### data_consents — Ley 1581 (Fase 2)
person_id FK R · consent_type VARCHAR(50) (`data_processing`,`image_use`,`whatsapp`,`push`) · granted BOOLEAN · granted_by_person_id FK people N (acudiente si es menor) · policy_version VARCHAR(20) · ip_address VARCHAR(45) · granted_at / revoked_at TIMESTAMP. INDEX(person_id, consent_type). Nunca se borra (prueba de autorización).

---

## 3. Gestión académica

### enrollments — matrícula por periodo (Fase 3)
student_id FK R · academic_period_id FK R · program_id FK R · academic_level_id FK R · academic_group_id FK N · shift_id FK N · enrollment_number VARCHAR(30) · enrollment_type (`new`,`continuing`,`transfer_in`,`readmission`) · status (`pre_enrolled`,`enrolled`,`withdrawn`,`cancelled`,`completed`) · enrolled_at DATE · withdrawn_at DATE NULL · notes TEXT · created_by FK users N.
UNIQUE(student_id, academic_period_id); UNIQUE(enrollment_number); INDEX(academic_group_id, status). Eliminación: R desde inscripciones; nunca se borra, se cancela.

### enrollment_movements — historial (Fase 3)
enrollment_id FK R · movement_type (`group_change`,`transfer`,`withdrawal`,`readmission`,`level_change`) · from_group_id / to_group_id FK N · effective_on DATE · reason TEXT · performed_by FK users N · created_at. INDEX(enrollment_id, effective_on). Inmutable.

### subject_offerings — oferta (Fase 3)
academic_period_id FK R · subject_id FK R · academic_group_id FK N (NULL = oferta abierta en educación superior) · code VARCHAR(40) · capacity SMALLINT NULL · weekly_hours DECIMAL(4,1) · credits TINYINT NULL · grading_scale_id FK R · status (`draft`,`active`,`closed`,`cancelled`) · grades_published_at TIMESTAMP NULL.
UNIQUE(academic_period_id, code); UNIQUE(academic_period_id, subject_id, academic_group_id); INDEX(academic_group_id).

### student_subject_enrollments — inscripción a asignatura (Fase 3)
enrollment_id FK R · subject_offering_id FK R · status (`active`,`cancelled`,`approved`,`failed`,`incomplete`) · enrolled_at DATE · cancelled_at DATE NULL · cancel_reason VARCHAR(255).
UNIQUE(enrollment_id, subject_offering_id); INDEX(subject_offering_id, status). Base de asistencia y notas (R).

### teaching_assignments — asignación docente (Fase 3)
subject_offering_id FK R · teacher_id FK R · role (`lead`,`assistant`,`substitute`) · starts_on DATE · ends_on DATE NULL · assigned_hours DECIMAL(4,1) · status (`active`,`ended`) · assigned_by FK users N.
INDEX(teacher_id, status); UNIQUE(subject_offering_id, teacher_id, starts_on).

### schedules — programación recurrente (Fase 3)
teaching_assignment_id FK R · classroom_id FK N · weekday TINYINT · start_time TIME · end_time TIME · valid_from DATE · valid_to DATE · status (`active`,`cancelled`) · is_override BOOLEAN default 0 · override_reason TEXT NULL · override_approved_by FK users N · created_by FK users N · SD.
INDEX(weekday, start_time, end_time) + INDEX(classroom_id, weekday). CHECK(end_time > start_time), CHECK(valid_to >= valid_from), CHECK(weekday BETWEEN 1 AND 7). Conflictos validados en `ScheduleConflictService`.

### schedule_changes — reprogramaciones (Fase 3)
schedule_id FK R · change_type (`created`,`updated`,`cancelled`,`override`) · before JSON · after JSON · reason TEXT · changed_by FK users N · created_at.

### class_sessions — sesión concreta (Fase 3)
schedule_id FK N (NULL = sesión extraordinaria) · teaching_assignment_id FK R · classroom_id FK N · session_date DATE · start_time, end_time TIME · status (`scheduled`,`held`,`cancelled`,`rescheduled`) · rescheduled_to_id FK class_sessions N · substitute_teacher_id FK teachers N · cancel_reason VARCHAR(255) · topic VARCHAR(255) NULL.
UNIQUE(schedule_id, session_date); INDEX(session_date, status); INDEX(teaching_assignment_id, session_date). Eliminación: R (tiene asistencia).

### attendance_records (Fase 4)
class_session_id FK R · student_subject_enrollment_id FK R · status (`present`,`absent`,`late`,`excused`,`authorized_leave`) · minutes_late SMALLINT NULL · notes VARCHAR(255) · leave_request_id FK N · recorded_by FK users R · recorded_at TIMESTAMP.
UNIQUE(class_session_id, student_subject_enrollment_id); INDEX(student_subject_enrollment_id, status).

### attendance_record_changes (Fase 4)
attendance_record_id FK R · old_status, new_status · reason TEXT · changed_by FK users R · created_at. Inmutable.

### teacher_session_records — ejecución docente (Fase 4)
class_session_id FK R UNIQUE · teacher_id FK R (quien dictó) · actual_start, actual_end TIME · status (`held`,`partial`,`not_held`) · novelty TEXT · recorded_by FK users R.

---

## 4. Evaluación

### grading_scales (Fase 5)
institution_id FK R · name · min_score DECIMAL(6,3) · max_score DECIMAL(6,3) · passing_score DECIMAL(6,3) · decimals TINYINT (0–3) · rounding_mode (`half_up`,`half_even`,`truncate`) · is_default BOOLEAN. CHECK(min_score < max_score AND passing_score BETWEEN min_score AND max_score).

### grading_scale_levels — desempeños (Fase 5)
grading_scale_id FK C · name (Bajo, Básico, Alto, Superior) · min_score · max_score · sort_order.

### assessment_periods — cortes (Fase 5)
academic_period_id FK R · name · sequence TINYINT · weight DECIMAL(5,2) · starts_on, ends_on DATE · status (`open`,`closed`) · closed_at, closed_by FK users N.
UNIQUE(academic_period_id, sequence). CHECK(weight > 0 AND weight <= 100). Suma = 100 validada antes de cerrar.

### assessment_categories (Fase 5)
assessment_period_id FK R · subject_offering_id FK C NULL (NULL = institucional) · name (Saber, Hacer, Ser, Parcial, Talleres…) · weight DECIMAL(5,2). CHECK(weight > 0 AND weight <= 100).

### assessments — actividades evaluativas (Fase 5)
subject_offering_id FK R · assessment_period_id FK R · assessment_category_id FK N · title VARCHAR(200) · description TEXT · weight DECIMAL(5,2) · max_score DECIMAL(6,3) NULL (NULL = escala) · due_date DATE NULL · status (`draft`,`published`,`archived`) · created_by FK users. INDEX(subject_offering_id, assessment_period_id). SD.

### grades (Fase 5)
assessment_id FK R · student_subject_enrollment_id FK R · score DECIMAL(6,3) NULL · is_excused BOOLEAN · comments VARCHAR(500) · recorded_by FK users R · recorded_at TIMESTAMP. UNIQUE(assessment_id, student_subject_enrollment_id). Nunca se borra; cambios → `grade_histories`.

### grade_histories (Fase 5)
grade_id FK R · old_score, new_score · reason · changed_by FK users · grade_change_request_id FK N · created_at.

### grade_change_requests (Fase 5)
grade_id FK R · requested_score DECIMAL(6,3) · reason TEXT · status (`pending`,`approved`,`rejected`) · requested_by FK users R · reviewed_by FK users N · reviewed_at · review_notes.

### final_grades — resultados (Fase 5)
student_subject_enrollment_id FK R · assessment_period_id FK R NULL (NULL = definitiva) · score DECIMAL(6,3) · performance_level VARCHAR(30) · computed_at · published_at NULL · is_locked BOOLEAN. UNIQUE(student_subject_enrollment_id, assessment_period_id) (NULL tratado con columna generada `period_key`).

---

## 5. Actividades, solicitudes, seguimiento y comunicación

### activities — planeación docente (Fase 5/6)
subject_offering_id FK R · class_session_id FK N · activity_type (`homework`,`project`,`reading`,`topic`,`exam`) · title · description · due_at DATETIME NULL · assessment_id FK N · created_by FK users. INDEX(subject_offering_id, due_at). SD. Campo `external_ref` reservado para LMS.

### leave_requests (Fase 6)
institution_id FK R · requester_person_id FK people R · subject_person_id FK people R (a quién aplica: estudiante o docente) · request_type (`student_leave`,`absence_justification`,`teacher_leave`,`work_absence`,`medical_leave`,`class_novelty`) · starts_at, ends_at DATETIME · reason TEXT · status (`pending`,`approved`,`rejected`,`cancelled`) · current_approver_id FK users N · resolved_at · SD. INDEX(status, request_type), INDEX(subject_person_id, starts_at).

### leave_request_approvals (Fase 6)
leave_request_id FK C · approver_id FK users R · decision (`approved`,`rejected`) · comments · decided_at. Historial inmutable.

### alert_rules (Fase 6)
institution_id FK R · alert_type (`low_grade`,`absences`,`failed_subjects`) · threshold DECIMAL(6,3) · window_days SMALLINT NULL · severity (`low`,`medium`,`high`) · is_active.

### academic_alerts (Fase 6)
student_id FK R · enrollment_id FK R · alert_rule_id FK N · subject_offering_id FK N · alert_type · severity · details JSON · status (`open`,`in_followup`,`resolved`,`dismissed`) · resolved_at. INDEX(status, severity).

### academic_followups (Fase 6)
student_id FK R · academic_alert_id FK N · followup_type (`meeting`,`improvement_plan`,`referral`,`observation`) · description TEXT (cast `encrypted` si `is_confidential`) · is_confidential BOOLEAN · commitments TEXT · due_on DATE · status · created_by FK users R · SD.

### notifications (Fase 6, estándar Laravel)
id CHAR(36) PK · type · notifiable_type/notifiable_id · data JSON · read_at. INDEX(notifiable_type, notifiable_id, read_at).

### notification_preferences (Fase 6)
user_id FK C · channel (`mail`,`database`,`push`,`whatsapp`) · event_type · enabled. UNIQUE(user_id, channel, event_type).

### announcements (Fase 6)
institution_id FK R · title · body TEXT · audience JSON (roles, sedes, grupos) · published_at · expires_at · created_by FK users · SD.

### attachments (Fase 2)
attachable_type VARCHAR(100) · attachable_id BIGINT · disk VARCHAR(30) · path VARCHAR(255) · original_name · mime_type · size_bytes INT UNSIGNED · checksum CHAR(64) · uploaded_by FK users N · retention_until DATE NULL · SD. INDEX(attachable_type, attachable_id). Descarga siempre vía endpoint autorizado (nunca URL pública).

### audit_logs (Fase 1)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| institution_id | FK institutions | sí | N |
| user_id | FK users | sí | N (conserva log si se elimina usuario) |
| event | VARCHAR(80) | no | p. ej. `user.roles_updated`, `auth.login` |
| auditable_type | VARCHAR(150) | sí | |
| auditable_id | BIGINT UNSIGNED | sí | |
| old_values, new_values | JSON | sí | solo campos relevantes, nunca contraseñas |
| ip_address | VARCHAR(45) | sí | |
| user_agent | VARCHAR(255) | sí | |
| created_at | TIMESTAMP | no | sin updated_at (inmutable) |
Índices: INDEX(auditable_type, auditable_id), INDEX(user_id, created_at), INDEX(event, created_at). Eliminación: nunca desde la aplicación; archivado por política de retención.

### report_runs (Fase 6)
user_id FK R · report_key · parameters JSON · format (`xlsx`,`csv`,`pdf`) · status (`queued`,`running`,`done`,`failed`) · file_path · expires_at.
