# Módulo Finanzas y cartera

Cobros a las familias y control de la cartera: tarifas por año y grado, cuotas automáticas, pagos con recibo, conciliación del extracto bancario, cartera por edades, acuerdos de pago, recordatorios y paz y salvo. Los valores se manejan en **pesos colombianos enteros**.

Menú: **Finanzas y cartera** (`/finanzas`) para tesorería, rectoría, secretaría y la administración; **Estado de cuenta** (`/estado-de-cuenta`) para las familias. La cuenta de cada estudiante está en `/finanzas/estudiantes/{id}` y se abre con el buscador de la parte superior.

Nuevo rol: **Tesorería** (`tesoreria`), con la cuenta demo `tesoreria@sige.test`.

## 1. Configuración

*Finanzas → Configuración*:

- **Conceptos de cobro**: matrícula, pensión, servicios y otros cobros.
  - *Opcional*: se cobra solo a quien toma el servicio, como transporte o alimentación.
  - *Causa mora*: el concepto genera recargo por mora.
- **Tarifas por año**: valor por cuota, número de cuotas mensuales y primer vencimiento.
  - Una tarifa «Todos los grados» aplica a menos que el grado tenga la suya; por ejemplo, la media puede tener otra pensión.
  - Si una tarifa ya generó cuotas, no se puede quitar ni cambiar su número de cuotas.
  - Si cambia el valor, las cuotas sin pagos toman el valor nuevo.
- **Reglas y datos de pago**:
  - recargo por mora (% mensual) y días de gracia;
  - banco, cuenta e instrucciones que ve la familia;
  - opción de exigir paz y salvo para renovar la matrícula.

## 2. Cuotas automáticas

- Al **matricular** a un estudiante (en Estudiantes, en una renovación o al matricular un aspirante), la plataforma genera sus cuotas del año si el año ya tiene tarifas.
- *Generar cuotas* hace lo mismo para todos los matriculados. Se puede repetir sin duplicar: hay una sola cuota por estudiante, tarifa y número de cuota.
- Quien se matricula a mitad de año no paga las pensiones ya vencidas, pero sí la matrícula.
- **Descuentos y becas** por estudiante y año:
  - pueden ser un porcentaje o un valor fijo por cuota;
  - aplican a un concepto o a todos;
  - recalculan las cuotas que no tienen pagos.
- **Servicios opcionales**:
  - al tomar uno se generan sus cuotas;
  - al retirarlo se anulan las cuotas futuras sin pagos;
  - al volver a tomarlo se reactivan.
- **Cobros adicionales**, como una salida pedagógica o un carné, se registran a mano en la cuenta del estudiante.

## 3. Pagos

- Tesorería registra el pago en efectivo, transferencia, consignación, tarjeta (datáfono) u otro medio, con la referencia bancaria.
- **Aplicación del pago**: se aplica a las cuotas elegidas o, si no se elige ninguna, a las más antiguas. Un pago puede cubrir varias cuotas. No se acepta un valor mayor que el saldo.
- **Recibo de caja**:
  - numeración consecutiva por año (`RC-2026-000001`);
  - PDF con los conceptos pagados y el saldo pendiente;
  - lo descargan tesorería y la familia.
- **Anular** un pago exige un motivo: las cuotas vuelven a quedar pendientes y el recibo queda marcado como *Anulado*.
- Una cuota solo se anula si no tiene pagos.
- Cada pago le llega a la familia como aviso en la campana.

## 4. Recargo por mora

Se calcula cada noche con la tarea programada `finance:late-fees` (01:15), o a mano con *Calcular recargos ahora*:

- **Fórmula**: porcentaje mensual × saldo vencido de la cuota × meses o fracción de mora.
- **Cuándo**: después de los días de gracia.
- **Qué no causa recargo**:
  - los conceptos sin «Causa mora»;
  - las cuotas de un acuerdo de pago.
- **Nunca disminuye**: un recargo ya causado no baja.

La institución debe revisar que la tasa no supere la de usura vigente.

## 5. Cartera y recordatorios

- **Cartera por edades**:
  - *Por vencer* son las cuotas que vencen en los próximos 30 días;
  - las cuotas vencidas se agrupan en 1–30, 31–60, 61–90 y más de 90 días;
  - tiene filtros por grado y búsqueda, y se exporta a Excel.
- **Recordatorios**: un aviso en la campana de los acudientes con el saldo vencido. Se envía como máximo uno por semana por estudiante.
- **Resumen**:
  - recaudo del mes y por medio de pago;
  - cartera vencida;
  - porcentaje de recaudo a la fecha y por grado;
  - recaudo de los últimos seis meses.

## 6. Acuerdos de pago

- **Crear un acuerdo**: tesorería elige cuotas vencidas y las refinancia en 2 a 12 cuotas mensuales nuevas.
- **Cuotas originales**: quedan *En acuerdo de pago* y ya no cuentan como vencidas.
- **Mientras el acuerdo está vigente**:
  - no se cobra recargo;
  - no se expide paz y salvo.
- **Cierre**: el acuerdo pasa a *Cumplido* cuando se paga la última cuota.
- **Anulación**: solo si el acuerdo no tiene pagos. Las cuotas originales vuelven a quedar pendientes.

## 7. Conciliación bancaria

1. Tesorería carga el extracto del banco en **CSV o Excel (.xlsx)**.
   - La primera fila debe tener columnas como *Fecha*, *Descripción*, *Referencia* y *Valor* (o *Crédito* / *Abono*).
   - Reconoce el separador (`;`, `,` o tabulador).
   - Acepta valores con formato colombiano (`1.250.000,00`) o con punto decimal.
   - Solo toma los **abonos**; los débitos y las filas que no son movimientos se omiten.
2. La plataforma sugiere el estudiante si la referencia o la descripción contiene su **código estudiantil o su documento**.
3. Tesorería concilia cada línea o todas las sugeridas a la vez. Al conciliar, se registra un pago por *consignación* con el valor del banco.
4. Las líneas que no corresponden (por ejemplo, intereses o un pago sin referencia que no se identifica) se marcan como *No corresponde*. A una línea sin referencia se le puede asignar el estudiante a mano.

## 8. Paz y salvo

- **Quién lo expide**: tesorería, desde la cuenta del estudiante.
- **Requisitos**:
  - el estudiante no tiene **saldo vencido**;
  - no tiene un acuerdo de pago vigente.
- **El documento**:
  - usa el registro del módulo Documentos: numeración `PYS-2026-000001`, código de verificación y QR verificable en `/verificar`;
  - certifica que el estudiante está a paz y salvo por lo causado hasta la fecha;
  - aclara si quedan cuotas por vencer.
- **Familia**: lo descarga desde *Estado de cuenta*.
- **Renovación de matrícula**: si la institución activa *Exigir paz y salvo*, la matrícula por lotes deja por fuera a los estudiantes con saldo vencido e indica el valor adeudado.

## 9. Familia

En *Estado de cuenta*, que funciona bien en el celular, el acudiente ve por cada hijo:

- su saldo vencido, con el recargo incluido, la próxima cuota y lo pagado en el año;
- la **referencia de pago**, que es el código del estudiante;
- los datos bancarios y las instrucciones;
- las cuotas pendientes y las pagadas;
- los recibos para descargar y el último paz y salvo.

Solo ve a sus propios hijos.

## Permisos

| Acción | Tesorería | Administración | Rectoría | Secretaría | Familia |
|---|---|---|---|---|---|
| Consultar cuentas, cartera y pagos | ✓ | ✓ | ✓ | ✓ | |
| Registrar pagos, conciliar, acuerdos, recordatorios, paz y salvo | ✓ | ✓ | | | |
| Anular pagos, cuotas y acuerdos | ✓ | ✓ | | | |
| Configurar conceptos, tarifas, reglas, descuentos y servicios | ✓ | ✓ | | | |
| Informes en Excel (cartera y exportación contable) | ✓ | ✓ | ✓ | | |
| Ver el estado de cuenta de sus hijos | | | | | ✓ |

Docentes, coordinación y estudiantes no tienen acceso.

**Privacidad y auditoría (Ley 1581)**:

- Cada pago, anulación, acuerdo, descuento, conciliación, exportación y descarga de recibo queda en la auditoría.
- Las observaciones de pagos y acuerdos se guardan cifradas.
- Los archivos de Excel advierten que contienen datos personales.

## API (`/api/v1/finance`)

| Método y ruta | Uso | Permiso |
|---|---|---|
| `GET overview` | Tablero de recaudo y cartera | `finance.view` |
| `GET portfolio`, `GET portfolio/excel` | Cartera por edades (filtros `bucket`, `level_id`, `search`) y su Excel | `finance.view` / `finance.reports` |
| `POST reminders` | Recordatorio a las familias con saldo vencido (`student_ids` opcional) | `finance.collect` |
| `GET payments`, `GET payments/excel?from&to` | Pagos del rango y exportación contable | `finance.view` / `finance.reports` |
| `GET payments/{id}/receipt` | Recibo en PDF | personal o familia del estudiante |
| `POST payments/{id}/void` | Anular un pago (`reason`) | `finance.void` |
| `GET students?q=` · `GET students/{id}` | Buscar estudiante · estado de cuenta | `finance.view` |
| `GET family` | Estado de cuenta de los hijos | `finance.view_own` |
| `POST students/{id}/payments` | Registrar un pago (`paid_on`, `amount`, `method`, `bank_reference`, `charge_ids`) | `finance.collect` |
| `POST students/{id}/charges` · `POST charges/{id}/void` | Cobro adicional · anular cuota | `finance.collect` / `finance.void` |
| `POST students/{id}/benefits` · `DELETE benefits/{id}` | Descuentos y becas | `finance.manage` |
| `PUT students/{id}/subscriptions` | Servicios opcionales del año | `finance.manage` |
| `POST students/{id}/plans` · `POST plans/{id}/cancel` | Acuerdo de pago | `finance.collect` / `finance.void` |
| `POST students/{id}/clearance` | Expedir paz y salvo (422 `has_debt` o `active_plan`) | `finance.collect` |
| `GET statements` · `POST statements` · `GET statements/{id}` | Extractos bancarios (archivo CSV o XLSX, hasta 5 MB) | `finance.collect` |
| `POST statements/{id}/match-suggested` · `POST bank-lines/{id}/match` · `POST bank-lines/{id}/ignore` | Conciliar | `finance.collect` |
| `GET configuration` · `PUT concepts` · `PUT schedules` · `POST generate` · `PUT settings` · `POST late-fees` | Configuración, generación de cuotas y recargos | `finance.view` / `finance.manage` |

Errores de negocio (422 con `code`): `overpayment`, `nothing_due`, `already_void`, `charge_has_payments`, `plan_has_payments`, `invalid_charges`, `schedule_in_use`, `duplicate_schedule`, `missing_columns`, `no_lines`, `unreadable_file`, `has_debt`, `active_plan`.

## Exportación contable

*Pagos → Exportar a contabilidad* descarga un Excel con un renglón por cada concepto pagado en el rango de fechas (fecha, recibo, estudiante, concepto, cuota, medio, referencia y valor), sin los pagos anulados. El colegio lo usa para cargar los movimientos en su programa contable.

## Datos de demostración

`php artisan migrate:fresh --seed` crea valores ficticios:

- **Tarifas 2026**:
  - matrícula de $480.000;
  - pensión de $420.000 en 10 cuotas, que es de $460.000 en décimo y undécimo;
  - transporte opcional de $180.000;
  - derechos de grado de $250.000 en undécimo.
- **Tarifas 2027**: las tarifas del año siguiente.
- **Pagos**: casi todo el año pagado, con deudores en las distintas edades de la cartera.
- **Descuentos**: uno por hermanos para Hugo, una beca y un descuento de empleado.
- **Casos especiales**:
  - un abono parcial;
  - un acuerdo de pago;
  - un recibo anulado;
  - un extracto de diciembre con tres consignaciones por conciliar, una sin referencia y una descartada.
- **Familia demo** (`acudiente@sige.test`):
  - Paola está al día;
  - Hugo debe la pensión de noviembre con recargo y tiene un recordatorio en la campana.
- **Reglas de mora**: recargo del 1,5 % mensual con 5 días de gracia.

Cuentas: `tesoreria@sige.test`, `rectoria@sige.test`, `acudiente@sige.test` (contraseña demo).

## Pruebas

- **Backend**: `tests/Feature/Api/V1/FinanceTest.php`. Cubre:
  - la generación de cuotas por grado, con becas, servicios y matrícula tardía;
  - el pago aplicado a las cuotas más antiguas, el recibo y la anulación;
  - los permisos;
  - el recargo por mora, la cartera, los recordatorios, el paz y salvo, el acuerdo de pago y la renovación con paz y salvo exigido;
  - la conciliación de un CSV con formato colombiano.
- **Frontend**: `src/features/finance/finance.test.tsx`.
- **Navegador**: `frontend/e2e/finanzas.cjs`, con 36 verificaciones como familia (en celular), tesorería, rectoría y docente. Las capturas están en `docs/evidencias/finanzas-*.png`.

## Pendiente

- **Pago en línea** (PSE o tarjeta con Wompi, PayU o ePayco):
  - requiere contratar la pasarela y su llave de API;
  - el pago entraría por el mismo registro de pagos, con el medio *Tarjeta* u *Otro* y la referencia de la pasarela.
- **Facturación electrónica ante la DIAN**: requiere un proveedor tecnológico autorizado. El recibo de caja no es factura electrónica.
- **Contabilidad completa (PUC)**: por ahora, la exportación contable a Excel.
- **Avisos por correo o WhatsApp**: hoy los avisos llegan a la campana de la plataforma.
