# Gestor de Contratos de Alquiler — Especificación para construir el MVP

> **Para el agente que construye la app.** Este documento es la fuente de verdad. Leelo completo antes de empezar.
> Contexto de producto (opcional): `../fichas/02-gestor-inteligente-de-contratos.md` y `../fichas/00-plataforma-base-propia.md`.

---

## 0. Reglas que no se negocian

1. **No se usa Thalamus Core, el SDK de Thalamus ni ningún servicio de Thalamus.** No hay integraciones con ellos, ni MCP `thalamus-docs`, ni `doc.thalamus.global`. Si algún documento del brainstorm (`contexto-brainstorm-thalamus.md`, `arquitectura-final-*.md`, `profundizacion-*.md`) dice lo contrario, **no aplica**: no lo uses como guía. Todo se desarrolla nativamente con el stack de este documento.
2. **Extracción con cita obligatoria.** Cada dato que extrae la IA trae la página y el fragmento literal del contrato de donde salió. El sistema verifica que la cita exista en el texto de esa página.
3. **Solo los datos validados por una persona disparan alertas.** Lo extraído queda como *sugerido* hasta que un usuario lo confirma o corrige. Un contrato no pasa a `active` sin sus campos críticos validados (6.3).
4. **Las fechas y alertas se calculan de forma determinista** a partir de los datos validados. La IA nunca calcula fechas de vencimiento, ajustes ni montos.
5. **No se codifican reglas legales** (plazos mínimos, índices obligatorios, topes de depósito): el marco normativo de alquileres en Argentina cambió varias veces en los últimos años. La app registra lo que dice cada contrato y **no da asesoramiento legal** (aviso visible en la app y en el README).
6. **Datos sensibles:** los contratos tienen nombres, DNI, CUIT, domicilios y montos. Los archivos son privados y se sirven solo por un endpoint autorizado; se registran las descargas; nada de datos personales en logs ni en URLs.
7. **La IA externa es opcional y se activa por empresa.** Sin API key, o con la IA desactivada en la empresa, se usa el driver `fake` (reglas y expresiones regulares) y la carga manual.
8. **Dinero con precisión decimal:** `DECIMAL(14,2)` en la base y `brick/math` o `bcmath` en PHP. Nada de `float`.
9. **Los tests no acceden a internet.**
10. **Trabajá en el entorno local** (XAMPP en Windows) y en la carpeta de la sección 2. No toques nada fuera de ella, salvo crear la base nueva.
11. **Construí la app completa siguiendo las etapas de la sección 12** sin pedir confirmación entre etapas, con un commit de git por etapa. Pará y preguntá solo si estás bloqueado.
12. No hardcodees anticipaciones de alertas, campos críticos, umbrales ni el modelo de IA: van en configuración, `.env` o la base.

## 1. Qué es la app

Una herramienta para **inmobiliarias y administradores de alquileres** que gestionan decenas o cientos de contratos de vivienda, comerciales y cocheras.

1. Se sube el PDF del contrato (uno o varios a la vez).
2. El sistema extrae locador, locatario, garantes, inmueble, fechas, plazo, monto, moneda, **ajustes** (índice y frecuencia), depósito, garantía, preaviso, punitorios y jurisdicción. **Cada dato muestra el párrafo exacto de donde salió.**
3. Un operador valida los datos con el PDF al lado.
4. El sistema calcula y avisa **a tiempo** cuándo vence cada contrato, cuándo hay que notificar, cuándo toca cada ajuste, cuándo vence el seguro de caución y cuándo hay que devolver el depósito.
5. Un tablero muestra qué pasa este mes: vencimientos, ajustes, preavisos y pendientes de validar.

## 2. Entorno y estructura

| Ítem | Valor |
|---|---|
| Sistema | Windows + XAMPP (Apache + MySQL/MariaDB). El usuario enciende XAMPP si hace falta. |
| Carpeta raíz | `C:\xampp\htdocs\gestor-contratos\` (si XAMPP está en otra ruta, usá su `htdocs`) |
| Backend | `gestor-contratos\backend\` (Laravel) |
| Frontend | `gestor-contratos\frontend\` (Angular) |
| Base de datos | **Nueva**: `gestor_contratos`, `utf8mb4` / `utf8mb4_unicode_ci`. Usuario por defecto de XAMPP (`root`, sin contraseña) salvo indicación. Sin tocar otras bases. |
| Base de tests | SQLite en memoria si `pdo_sqlite` está habilitado; si no, `gestor_contratos_test`. |
| Archivos | Disco privado `storage/app/private/contracts/{company_id}/{contract_id}/` (nunca en `public`) |
| Git | Repositorio en la raíz con `.gitignore` adecuado (incluye `storage/app/private`). |

**Cómo se ejecuta en local:**
- API: `php artisan serve` → `http://localhost:8000` (o Apache desde `backend/public`; elegí la opción más simple y documentala).
- Frontend: `ng serve` → `http://localhost:4200`, con proxy `/api`.
- Cola: driver `database`; `php artisan queue:work --timeout=300`.
- Scheduler: `php artisan schedule:work`.
- Mail: `MAIL_MAILER=log` en local.

### Versiones
- **Laravel:** la última estable. **Verificá `php -v` antes de instalar**: si el PHP de XAMPP no alcanza, usá la última versión de Laravel compatible y anotalo (o avisá si conviene actualizar PHP).
- **Angular:** la última estable compatible con el Node instalado.
- Verificá Composer, npm y las extensiones `fileinfo`, `mbstring` y `bcmath`.

## 3. Stack y decisiones técnicas

| Tema | Decisión |
|---|---|
| API | Laravel, REST JSON bajo `/api/v1` |
| Autenticación | Sanctum con tokens Bearer |
| Multi-empresa | Una sola base, `company_id` en las tablas de negocio + **global scope**; aislamiento con test |
| Texto del PDF | Extracción **por página** con `smalot/pdfparser` (o equivalente). Si una página no tiene texto (escaneada), se marca `needs_ocr`. |
| PDFs escaneados | Con el driver `anthropic`, el PDF se envía completo a la API de Claude como documento (verificá en la documentación oficial el soporte vigente de PDFs y sus límites de páginas y tamaño). Con `fake`, el contrato escaneado queda en "Requiere carga manual". **No instalar Tesseract ni Ghostscript** en el MVP. |
| IA | Interfaz `ContractExtractor` con drivers `fake` y `anthropic` (sección 7) |
| Visor de PDF | `pdfjs-dist` o `ngx-extended-pdf-viewer` en Angular, con búsqueda y resaltado de texto en una página |
| Búsqueda | Índice `FULLTEXT` de MySQL sobre el texto de las páginas y los campos principales |
| Frontend | Angular con componentes standalone, signals, **Angular Material**, español (es-AR), responsive |
| Formatos | Fechas dd/mm/aaaa; moneda `$ 1.234,56` y `US$ 1.234,56` |
| Zona horaria | `America/Argentina/Buenos_Aires` |
| Tests | PHPUnit o Pest; tests mínimos de servicios en Angular |
| Calidad | Pint y ESLint; código en inglés, UI en español |

## 4. Roles

| Rol | Qué puede hacer |
|---|---|
| `owner` | Todo en su empresa: configuración (alertas, campos críticos, IA activada o no), usuarios, contratos, importaciones, dashboard y registro de accesos |
| `agent` (operador) | Inmuebles, personas, contratos, carga y validación, ajustes, notas; ve los contratos de todos (o solo los asignados, si la empresa activa `agents_see_only_assigned`) |

## 5. Modelo de datos

Todas las tablas tienen `id`, `created_at` y `updated_at`, con foreign keys indexadas.

### 5.1 Empresa y usuarios
**companies**
- `name`, `slug`, `cuit`, `address`, `phone`, `email`, `logo_path` (nullables), `timezone`
- `ai_enabled` (bool, por defecto `false`)
- `alert_settings` (JSON con anticipaciones en días; por defecto: vencimiento `[90, 60, 30]`, preaviso `[30, 7]`, ajuste `[15, 0]`, seguro `[30]`, devolución de depósito `[0]`)
- `critical_fields` (JSON; por defecto la lista de 6.3)
- `agents_see_only_assigned` (bool)

**users**: `company_id`, `name`, `email`, `password`, `role` (`owner` | `agent`), `is_active`, `daily_digest` (bool, por defecto `true`)

### 5.2 Inmuebles y personas
**properties**: `company_id`, `type` (`vivienda` | `comercial` | `cochera` | `oficina` | `otro`), `address_line`, `unit` (piso o depto), `city`, `province`, `postal_code`, `notes`

**parties** (personas y empresas): `company_id`, `kind` (`person` | `company`), `full_name`, `document_type` (`DNI` | `CUIT` | `CUIL` | `PASAPORTE` | `otro`), `document_number`, `email`, `phone`, `address`, `notes`. Única por (`company_id`, `document_type`, `document_number`) cuando el documento existe.

### 5.3 Contratos
**contracts**
- `company_id`, `property_id` (nullable hasta validar), `parent_contract_id` (nullable: adendas y renovaciones), `relation` (`original` | `addendum` | `renewal`)
- `contract_type` (`vivienda` | `comercial` | `cochera` | `otro`)
- `status`: `draft` | `extracting` | `to_validate` | `active` | `ending_soon` | `expired` | `terminated` | `renewed`
- `responsible_user_id`
- Fechas: `signed_date`, `start_date`, `end_date`, `duration_months`
- Alquiler: `rent_amount`, `rent_currency` (`ARS` | `USD`), `payment_day` (1–31), `payment_method_text`
- Ajuste:
  - `adjustment_type` (`none` | `index` | `fixed_pct` | `fixed_amount_schedule` | `other`)
  - `adjustment_index` (`ICL` | `IPC` | `CVS` | `CER` | `UVA` | `casa_propia` | `otro` | null)
  - `adjustment_frequency_months`, `adjustment_pct` (para `fixed_pct`), `adjustment_text` (cláusula resumida), `first_adjustment_date` (nullable; por defecto `start_date + frecuencia`)
- Depósito: `deposit_amount`, `deposit_currency`, `deposit_return_text`
- Garantía: `guarantee_type` (`propietaria` | `seguro_caucion` | `recibo_sueldo` | `fianza_personal` | `otra` | `ninguna`), `guarantee_text`, `insurance_policy_number`, `insurance_end_date`
- Rescisión y preaviso: `early_termination_text`, `notice_days` (preaviso para notificar la no renovación o la rescisión), `early_termination_penalty_text`
- Otros: `late_interest_text`, `expenses_text` (quién paga expensas, impuestos y servicios), `jurisdiction`, `renewal_text`, `special_clauses_text`
- Extracción: `schema_version`, `extractor_driver`, `extractor_version`, `overall_confidence`, `ai_tokens_in`, `ai_tokens_out`
- `activated_at`, `activated_by`, `terminated_at`, `termination_reason`

**contract_parties**: `contract_id`, `party_id`, `role` (`locador` | `locatario` | `garante` | `apoderado` | `administrador`), `signer` (bool)

**contract_documents**: `contract_id`, `kind` (`contract` | `addendum` | `insurance` | `other`), `original_name`, `path`, `mime`, `size`, `sha256` (evita duplicados), `pages`, `has_text` (bool), `uploaded_by`

**document_pages**: `contract_document_id`, `page_number`, `text` (longtext, con índice FULLTEXT), `needs_ocr` (bool)

**assertions** (datos extraídos y su validación)
- `contract_id`, `field` (nombre del campo de `contracts` o un campo especial como `parties[0].full_name`), `value` (JSON), `value_display` (texto legible)
- `page_number`, `quote` (cita literal, máximo 400 caracteres), `quote_verified` (bool), `confidence` (0–1)
- `source` (`ai` | `rule` | `user`), `status` (`suggested` | `validated` | `corrected` | `rejected`)
- `validated_by`, `validated_at`, `previous_value` (JSON, si se corrigió)

**rent_history** (montos vigentes): `contract_id`, `amount`, `currency`, `valid_from`, `reason` (`initial` | `adjustment` | `addendum` | `manual`), `index_name`, `index_from_value`, `index_to_value`, `pct_applied`, `notes`, `created_by`

**contract_events** (fechas importantes calculadas)
- `contract_id`, `type` (`end_of_contract` | `notice_deadline` | `adjustment_due` | `insurance_expiry` | `deposit_return`), `due_date`, `title`, `details` (JSON)
- `status` (`pending` | `done` | `dismissed`), `done_by`, `done_at`, `notes`

**event_notifications** (envíos hechos, para no duplicar): `contract_event_id`, `user_id`, `offset_days`, `channel` (`mail` | `database`), `sent_at`. Único por (`contract_event_id`, `user_id`, `offset_days`, `channel`).

**contract_notes**: `contract_id`, `user_id`, `body`
**contract_status_history**: `contract_id`, `user_id` (nullable si fue el sistema), `from_status`, `to_status`

### 5.4 Importaciones, auditoría y métricas
**upload_batches**: `company_id`, `user_id`, `files_total`, `files_done`, `files_failed`, `status`
**csv_imports**: `company_id`, `user_id`, `file_path`, `status` (`preview` | `applied` | `rolled_back` | `failed`), `rows_total`, `rows_ok`, `rows_error`, `errors` (JSON)
**access_logs**: `company_id`, `user_id`, `contract_id`, `action` (`view_document` | `download_document` | `export`), `ip_hash`
**usage_events**: `company_id`, `user_id`, `type` (`CONTRACT_UPLOADED`, `CONTRACT_EXTRACTED`, `CONTRACT_VALIDATED`, `ALERT_SENT`, `ADJUSTMENT_RECORDED`), `payload` (JSON)

Además, las tablas estándar de Laravel: `personal_access_tokens`, `jobs`, `failed_jobs`, `notifications` y `cache`.

## 6. Reglas de negocio

### 6.1 Ciclo de un contrato
```
subida del PDF → draft → extracting (job) → to_validate
  → validación de campos críticos → active
  → (job diario) ending_soon cuando falta ≤ el mayor aviso de vencimiento
  → expired (pasó end_date sin acción) | terminated (rescisión registrada) | renewed (se cargó la renovación)
```
- También se puede crear un contrato **a mano**, sin PDF o con PDF pero sin extracción, y cargar los campos directamente. Esos valores quedan como `source = user`, ya validados.
- **Adenda:** se sube asociada a un contrato (`relation = addendum`). Sus datos extraídos proponen cambios sobre el contrato padre (por ejemplo, nueva fecha de fin o nuevo monto). Al validarlos, se actualiza el padre, se registra en el historial y se regeneran los eventos.
- **Renovación:** contrato nuevo con `parent_contract_id`; al activarlo, el anterior pasa a `renewed`.

### 6.2 Extracción y verificación de citas
- Al terminar la extracción, cada dato se guarda como una `assertion` con estado `suggested`.
- **Verificación de cita:** se normalizan los textos (minúsculas, sin tildes, espacios colapsados) y se busca la cita en el texto de la página indicada; si no está, en las demás páginas (y se corrige la página). Si no aparece, `quote_verified = false`, la confianza baja a ≤ 0,4 y la UI muestra "Cita no encontrada en el documento: revisar con atención". En páginas escaneadas, la cita no se puede verificar y se muestra "Documento escaneado: verificar visualmente".
- **Consistencia** (reglas deterministas que generan advertencias, no bloqueos): `end_date` anterior a `start_date`; `duration_months` que no coincide con las fechas (±1 mes); `payment_day` fuera de rango; ajuste por índice sin frecuencia; monto 0; locador igual a locatario.

### 6.3 Campos críticos (configurables por empresa)
Por defecto: locador (al menos uno), locatario (al menos uno), inmueble (dirección), `start_date`, `end_date`, `rent_amount`, `rent_currency`, `adjustment_type` (y, si es `index`, también `adjustment_index` y `adjustment_frequency_months`; si es `fixed_pct`, `adjustment_pct` y la frecuencia) y `notice_days` (puede validarse como "no informado").

**No se puede activar** un contrato si algún campo crítico no está `validated` o `corrected`. El botón "Activar" muestra qué falta.

### 6.4 Generación de eventos (determinista, con tests)
Se ejecuta al activar el contrato y cada vez que cambia un campo validado relevante. Se regeneran los eventos `pending` futuros sin tocar los `done` ni los `dismissed`.
- `end_of_contract`: `due_date = end_date`.
- `notice_deadline`: `due_date = end_date − notice_days` (solo si `notice_days` existe).
- `adjustment_due`: para `index` y `fixed_pct`, una fecha cada `adjustment_frequency_months` desde `first_adjustment_date` (o `start_date + frecuencia`) hasta antes de `end_date`. Generar **todas** las fechas del contrato. Si el día no existe en ese mes (por ejemplo, un 31), usar el último día del mes.
- `insurance_expiry`: `due_date = insurance_end_date` (si existe).
- `deposit_return`: `due_date = end_date`.
- Cada evento tiene `title` legible: "Vence el contrato de Av. Siempreviva 742 – 3°B", "Ajuste ICL (cada 4 meses) – Juan Pérez".

### 6.5 Avisos (job diario, por ejemplo a las 8:00)
- Para cada evento `pending`, si `due_date − hoy` coincide con alguna anticipación de `alert_settings` para su tipo, se notifica al responsable (o a los `owner` si no hay responsable), por mail y por notificación interna. Si el usuario tiene `daily_digest`, se agrupa todo en **un solo mail diario**.
- **Sin duplicados:** se controla con `event_notifications`.
- Si el job no corrió algún día (PC apagada), al volver a correr se envían como "atrasados" los avisos con `offset` no enviado y `due_date` todavía no vencido, una sola vez.
- El mismo job pasa los contratos a `ending_soon` o `expired` según corresponda.

### 6.6 Ajustes
- Al llegar un `adjustment_due`, el usuario abre "Registrar ajuste":
  - **`fixed_pct`:** el sistema calcula `nuevo = vigente × (1 + pct/100)` con redondeo a 2 decimales y lo propone; el usuario confirma.
  - **`index`:** el usuario carga el valor del índice al inicio y al final del período (o el porcentaje publicado) y el sistema calcula el nuevo monto. Se muestra un recordatorio: "Consultá el valor oficial del índice en la fuente correspondiente". **El MVP no descarga índices automáticamente.**
  - **`other`:** se carga el monto a mano.
- Se guarda en `rent_history`, el evento pasa a `done` y el monto vigente del contrato se actualiza (`rent_amount` refleja siempre el vigente; el inicial queda en `rent_history` con `reason = initial`).

### 6.7 Seguridad y privacidad
- PDFs solo en el disco privado; descarga y vista por endpoint autorizado con registro en `access_logs`.
- Hash `sha256` para detectar el mismo PDF subido dos veces ("Este documento ya está cargado en el contrato X").
- `owner` puede **eliminar el PDF original** y conservar los datos validados (para clientes que no quieren guardar el documento).
- Con `ai_enabled = false`, ningún dato sale de la máquina. El README explica qué se envía al proveedor de IA cuando se activa.
- Aviso fijo en la app: "Esta herramienta organiza la información de tus contratos. No constituye asesoramiento legal."

## 7. Extracción con IA (`ContractExtractor`)

**Entrada:** el texto por página (con marcadores `--- Página N ---`) o el PDF completo (driver `anthropic` con documento escaneado), más el **esquema de campos** con descripciones en español.

**Salida (JSON validado contra un esquema):**
```json
{
  "contract_type": { "value": "vivienda", "page": 1, "quote": "destinado exclusivamente a vivienda familiar", "confidence": 0.95 },
  "start_date":   { "value": "2026-03-01", "page": 1, "quote": "a partir del día 1 de marzo de 2026", "confidence": 0.97 },
  "end_date":     { "value": "2028-02-29", "page": 1, "quote": "finalizando el 29 de febrero de 2028", "confidence": 0.97 },
  "rent_amount":  { "value": "650000.00", "page": 2, "quote": "PESOS SEISCIENTOS CINCUENTA MIL ($ 650.000)", "confidence": 0.95 },
  "adjustment_type": { "value": "index", "page": 2, "quote": "se actualizará cada cuatro (4) meses conforme el IPC", "confidence": 0.9 },
  "parties": [
    { "role": "locador", "full_name": "...", "document_type": "DNI", "document_number": "...", "page": 1, "quote": "...", "confidence": 0.9 }
  ],
  "property": { "address_line": "...", "unit": "3° B", "city": "...", "page": 1, "quote": "...", "confidence": 0.9 },
  "warnings": [ "El contrato menciona un anexo que no está en el documento" ]
}
```

**Reglas:**
- Si un campo no aparece en el contrato: `value: null` con `quote: null`. **No inventar.**
- Fechas en ISO; montos como string decimal; montos escritos en letras y números → priorizar el número y advertir si no coinciden.
- Valores fuera del esquema (por ejemplo, un índice desconocido) → `otro` con el texto en el campo `*_text`.
- JSON inválido → un reintento; si falla de nuevo, el contrato queda en `to_validate` sin datos sugeridos, con el error visible para cargar a mano.
- Registrar tokens y costo estimado (precios por millón de tokens en configuración).

**Drivers:**
- **`fake`** (por defecto si no hay API key o `ai_enabled = false`): reglas y expresiones regulares sobre el texto, pensadas para los **contratos de ejemplo de la sección 8**.
  - Fechas del tipo "1 de marzo de 2026" y "01/03/2026".
  - Montos `$ 650.000` / `US$ 800` / "dólares estadounidenses".
  - Plazos "veinticuatro (24) meses".
  - Índices (ICL, "Índice para Contratos de Locación", IPC, CVS, CER, UVA, Casa Propia).
  - Frecuencia ("cada cuatro (4) meses", "trimestral", "semestral").
  - Porcentajes fijos, preaviso en días, depósito, tipo de garantía y partes con DNI o CUIT.
  - Siempre devuelve la cita literal de donde sacó el dato.
- **`anthropic`**: API de Claude por HTTP con el cliente de Laravel. Variables: `ANTHROPIC_API_KEY` y `AI_MODEL`. **El ID del modelo va en `.env`: consultá la documentación oficial de Anthropic para elegir uno vigente y no lo hardcodees.** La API key la carga el usuario en `.env`: no la pidas por chat ni la escribas en archivos versionados.

## 8. Contratos de ejemplo (seed, demo y tests)

El seeder genera **4 contratos de ejemplo en PDF** (con texto, armados con `barryvdh/laravel-dompdf` desde plantillas Blade) con **datos ficticios**: nombres inventados, DNI y CUIT ficticios con formato válido y direcciones genéricas. Fechas **relativas a la fecha de ejecución del seed**, para que haya alertas próximas. Junto a cada uno, un fixture JSON con los valores esperados (para los tests del driver `fake`).

1. **Vivienda en pesos, ajuste por IPC cada 4 meses:** 24 meses, depósito de un mes, garantía propietaria, preaviso de 30 días, inicio hace 22 meses (vence pronto).
2. **Local comercial en dólares, sin ajuste:** 36 meses, US$, seguro de caución con vencimiento de póliza dentro de 20 días, preaviso de 60 días.
3. **Vivienda en pesos, ajuste fijo del 8 % trimestral:** 12 meses, garante con recibo de sueldo, sin preaviso informado.
4. **Cochera en pesos, ajuste por ICL semestral, con una adenda** que extiende el plazo 6 meses y fija un nuevo monto (PDF de adenda separado).

Además, un PDF **sin texto** (una imagen embebida con texto) para probar el flujo "Documento escaneado" con el driver `fake` (debe quedar "Requiere carga manual").

## 9. API (`/api/v1`)

JSON; errores de validación en el formato 422 de Laravel; listados paginados (máximo 100 por página).

### Autenticación y configuración
- `POST /auth/register` (empresa + owner) · `POST /auth/login` · `POST /auth/logout` · `GET /auth/me`
- `GET/PUT /company` (owner: datos, IA activada, alertas, campos críticos, visibilidad) · `CRUD /users` (owner) · `GET /access-logs` (owner)

### Inmuebles y personas
`CRUD /properties` · `CRUD /parties` (con búsqueda por nombre o documento) · `GET /parties/{id}/contracts`

### Contratos
| Método | Ruta | Descripción |
|---|---|---|
| POST | `/contracts/upload` | Uno o varios PDFs (multipart) + `relation?`, `parent_contract_id?`. Crea contratos en `draft`, un lote y encola la extracción |
| GET | `/upload-batches/{id}` | Progreso del lote |
| POST | `/contracts` | Alta manual |
| GET | `/contracts` | Filtros: `status`, `contract_type`, `responsible_user_id`, `currency`, `ends_from`, `ends_to`, `adjustment_index`, `q` (full-text) |
| GET | `/contracts/{id}` | Contrato con partes, inmueble, documentos, aserciones, advertencias, eventos, historial de montos y notas |
| PUT | `/contracts/{id}` | Edición directa de campos (queda `source = user`, validado) |
| POST | `/contracts/{id}/extract` | Reintentar la extracción |
| GET | `/contracts/{id}/documents/{docId}` | Vista o descarga autorizada (registra acceso) |
| DELETE | `/contracts/{id}/documents/{docId}` | owner: elimina el PDF y conserva los datos |
| PATCH | `/assertions/{id}` | `{status: validated\|corrected\|rejected, value?}` |
| POST | `/contracts/{id}/assertions/validate-all` | Valida en bloque las aserciones con `quote_verified` y confianza ≥ umbral (configurable, por defecto 0,85) |
| POST | `/contracts/{id}/activate` | Verifica los campos críticos y genera los eventos |
| POST | `/contracts/{id}/terminate` | `{date, reason}` |
| POST | `/contracts/{id}/renew` | Crea la renovación en `draft` con los datos copiados |
| POST | `/contracts/{id}/rent-adjustments` | Registra un ajuste (6.6) |
| GET | `/contracts/{id}/rent-adjustments/preview` | Cálculo propuesto para `fixed_pct` o con valores de índice |
| CRUD | `/contracts/{id}/notes` | Notas |

### Eventos, búsqueda y dashboard
- `GET /events?from=&to=&type=&status=` (calendario o agenda) · `PATCH /events/{id}` (`done` o `dismissed` con nota)
- `GET /search?q=` (full-text sobre páginas y campos, con fragmento y página del resultado)
- `GET /dashboard`
- `GET /notifications` · `POST /notifications/read`

### Importación CSV (para quienes tienen los contratos en Excel)
`GET /csv-imports/template` · `POST /csv-imports` (vista previa con errores por fila) · `POST /csv-imports/{id}/apply` · `POST /csv-imports/{id}/rollback`. Los contratos importados por CSV entran con `source = user` (validados) y sin PDF; se puede adjuntar el PDF después.

## 10. Pantallas (Angular)

### 10.1 Autenticación
Login, registro y logout.

### 10.2 Dashboard (pantalla principal)
- Tarjetas: contratos activos; vencen en 30, 60 y 90 días; ajustes de este mes; preavisos próximos; pólizas por vencer; **pendientes de validar**.
- "Esta semana": lista de eventos con acción directa ("Registrar ajuste", "Marcar hecho").
- Total mensual de alquileres vigentes, por moneda.
- Contratos con advertencias de consistencia.

### 10.3 Carga de contratos
- Zona de arrastrar y soltar para **uno o varios PDFs** (con opción "Es una adenda de…").
- Progreso del lote por archivo (subido → extrayendo → listo para validar / requiere carga manual / error).
- Aviso de duplicado por hash.

### 10.4 Validación (pantalla clave)
- **Izquierda:** visor del PDF con navegación por páginas.
- **Derecha:** campos agrupados (Partes, Inmueble, Plazo, Alquiler, Ajuste, Depósito y garantía, Rescisión y preaviso, Otros). Cada campo muestra:
  - valor sugerido (editable);
  - **chip de confianza** (verde ≥ 0,85, ámbar 0,5–0,85, rojo < 0,5);
  - ícono de **cita**: al hacer clic, el visor va a esa página y **resalta el fragmento**;
  - acciones "Validar", "Corregir" y "No figura en el contrato".
- Los campos críticos van marcados; un contador "Faltan 3 campos críticos".
- Botón "Validar todo lo verificado con alta confianza".
- Advertencias de consistencia arriba.
- Botón **"Activar contrato"** (deshabilitado hasta completar los críticos) que muestra los eventos que se van a generar.
- Para documentos escaneados con el driver `fake`: formulario de carga manual junto al visor.

### 10.5 Listado y detalle de contratos
- **Listado:** tabla con inmueble, locatario, tipo, estado, vencimiento (con días restantes y colores), monto vigente, próximo ajuste y responsable; filtros y búsqueda.
- **Detalle (pestañas):** Resumen · Partes · Ajustes y montos (historial + botón "Registrar ajuste") · Eventos · Documentos (PDF original, adendas, póliza) · Datos extraídos (aserciones con cita y estado) · Notas · Historial.

### 10.6 Agenda de eventos
Vista de calendario mensual y vista de lista, con filtros por tipo y responsable, y acciones "Hecho" o "Descartar" con nota.

### 10.7 Búsqueda
Buscador global ("cláusula de mascotas", "Pérez", "ICL"): resultados con contrato, página y fragmento resaltado; al hacer clic se abre el visor en esa página.

### 10.8 Inmuebles y personas
ABM con los contratos asociados a cada uno.

### 10.9 Configuración (owner)
Datos de la empresa, **activar IA externa** (con explicación de qué datos se envían), anticipaciones de alertas por tipo, campos críticos, visibilidad de operadores, umbral para "validar todo", usuarios, importación CSV y registro de accesos.

## 11. Calidad, tests y seguridad

### 11.1 Tests obligatorios (sin red)
- Autenticación, roles y **aislamiento entre empresas** (contratos, documentos, personas, inmuebles, eventos y búsqueda).
- **Documentos:** no se pueden descargar sin autorización ni de otra empresa; cada descarga registra acceso; el hash evita duplicados.
- **Extracción con el driver `fake`:** cada uno de los 4 contratos de ejemplo produce los valores del fixture (con cita); el PDF sin texto queda en "Requiere carga manual".
- **Verificación de citas:** cita exacta, cita con distinta normalización (tildes y espacios), cita en otra página (se corrige la página), cita inexistente (`quote_verified = false` y confianza baja).
- JSON inválido → reintento → contrato en `to_validate` sin sugerencias y con error visible.
- **Bloqueo de activación** sin campos críticos validados; los campos críticos configurables cambian el comportamiento.
- **Eventos:** fechas correctas para cada tipo; ajustes con meses de distinto largo (31 → último día del mes, 29 de febrero en años bisiestos y no bisiestos); regeneración al corregir datos sin tocar los eventos `done`; adenda que cambia `end_date` regenera los eventos.
- **Avisos:** se envían en las anticipaciones configuradas; no se duplican; el digest agrupa en un mail; los atrasados se envían una sola vez; transición a `ending_soon` y `expired`.
- **Ajustes:** cálculo de `fixed_pct` con decimales exactos; cálculo con valores de índice; actualización del monto vigente e historial.
- Importación CSV con errores por fila y rollback.
- Búsqueda full-text limitada a la empresa del usuario.

### 11.2 Seguridad
- Contraseñas con hash; Form Requests; Policies en todos los recursos.
- CORS solo para `http://localhost:4200` en local (configurable).
- Archivos privados, validación de tipo (solo PDF; máximo 20 MB, configurable).
- Contenido de los contratos siempre escapado en la UI (texto, nunca HTML).
- La API key y los datos personales no se escriben en logs.

## 12. Etapas (un commit al terminar cada una)

1. **Preparación:** verificar PHP, Composer, Node, npm y extensiones; estructura, git y base `gestor_contratos`; instalar Laravel y Angular; API ↔ frontend con proxy.
2. **Base:** migraciones completas, modelos, global scope, Sanctum, registro, login y roles; inmuebles y personas (API + pantallas); seeders de empresa y usuarios demo; tests de autenticación y aislamiento.
3. **Contratos y documentos (sin IA):** alta manual, subida de PDFs a disco privado, extracción de texto por página, visor de PDF, detalle con pestañas, partes, notas, historial y estados; descarga autorizada con registro; tests.
4. **Extracción y validación:** `ContractExtractor` con drivers `fake` y `anthropic`; aserciones con verificación de citas; advertencias de consistencia; **pantalla de validación** con resaltado de citas; campos críticos y activación; generación de los 4 contratos de ejemplo y el escaneado; tests de extracción con fixtures.
5. **Eventos, avisos y ajustes:** generador de eventos; job diario con notificaciones, digest y anti-duplicado; estados automáticos; registro de ajustes con cálculo; adendas y renovaciones; tests de fechas y avisos.
6. **Dashboard, agenda y búsqueda:** dashboard; calendario y lista de eventos; búsqueda full-text con fragmentos; notificaciones internas en la UI; tests.
7. **Carga masiva:** subida de varios PDFs en lote con progreso; importación CSV con vista previa y rollback; tests.
8. **Cierre:** configuración completa (IA, alertas, campos críticos), eliminación del PDF original, registro de accesos; README; revisión de textos, estados vacíos, errores y formatos; Pint y ESLint; todos los tests en verde.

## 13. Datos de demo (seeders)

- Empresa "Inmobiliaria Austral" (IA desactivada por defecto), con usuarios (credenciales de prueba, solo para local):
  - `owner@demo.test` / `password`
  - `operador@demo.test` / `password`
- Los **4 contratos de ejemplo** de la sección 8 (algunos validados y activos, uno en `to_validate` para mostrar la pantalla de validación) y el PDF escaneado.
- Unos 20 contratos más, cargados como si vinieran de un CSV (sin PDF), con fechas relativas a hoy para que el dashboard muestre vencimientos, ajustes y preavisos en las próximas semanas, más algunos vencidos y uno rescindido.
- Inmuebles y personas ficticias asociadas.
- Una segunda empresa "Administración Ejemplo", con datos propios, para probar el aislamiento.

## 14. Entregables

- App funcionando en `C:\xampp\htdocs\gestor-contratos\`.
- `README.md` con:
  - requisitos y versiones
  - instalación, base y `.env` (incluidos `ANTHROPIC_API_KEY` y `AI_MODEL`)
  - comandos para levantar la API, el frontend, la cola y el scheduler (y nota: **sin el scheduler corriendo no hay avisos**)
  - cómo correr los tests
  - usuarios de demo
  - cómo funciona sin IA y cómo activarla
  - **qué datos se envían al proveedor de IA** cuando se activa
  - aviso de que no es asesoramiento legal
  - decisiones que difieran de este documento
  - costo aproximado de IA por contrato medido
  - pendientes
- Todos los tests en verde.
- Un commit por etapa.

## 15. Fuera de alcance (no construir)

- OCR local (Tesseract) y procesamiento de imágenes de PDFs escaneados sin el driver `anthropic`.
- Descarga automática de índices (ICL, IPC, CVS, etc.).
- Consultas en lenguaje natural sobre toda la cartera (solo búsqueda full-text y filtros).
- Cobranza, recibos, liquidaciones a propietarios, expensas o contabilidad.
- Firma electrónica, redacción o generación de contratos nuevos.
- Análisis legal o de riesgo de cláusulas.
- Alertas por WhatsApp o Slack, y push.
- Portal para inquilinos o propietarios.
- Cualquier cosa de Thalamus Core o su SDK.
