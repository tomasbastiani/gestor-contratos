# Gestor de Contratos de Alquiler

Herramienta para inmobiliarias y administradores de alquileres: se suben los PDF de los contratos, el sistema extrae los datos **con la cita literal de donde salió cada uno**, una persona los valida con el PDF al lado y, desde ahí, el sistema calcula y avisa a tiempo vencimientos, preavisos, ajustes, pólizas y devoluciones de depósito.

> **Aviso:** esta herramienta organiza la información de tus contratos. **No constituye asesoramiento legal.** No codifica reglas legales (plazos mínimos, índices obligatorios, topes de depósito): registra lo que dice cada contrato.

La especificación completa está en [`SPEC.md`](SPEC.md) y las reglas para quien mantiene el código en [`CLAUDE.md`](CLAUDE.md).

---

## Requisitos y versiones

| Componente | Versión usada | Nota |
|---|---|---|
| Windows + XAMPP | MariaDB 10.4, Apache | MySQL tiene que estar encendido |
| PHP | 8.0.15 (el de XAMPP) | extensiones `fileinfo`, `mbstring`, `bcmath`, `gd`, `pdo_mysql`, `pdo_sqlite` |
| Composer | 2.7 | |
| Laravel | **9.52** | la última compatible con PHP 8.0 (ver Decisiones) |
| Node / npm | 20.11.0 / 10.2 | |
| Angular / Angular Material | **17.3** | la última compatible con Node 20.11.0 (ver Decisiones) |
| pdf.js (`pdfjs-dist`) | 3.11.174 | visor de PDF con resaltado |
| Librerías PHP | `smalot/pdfparser`, `barryvdh/laravel-dompdf`, `brick/math`, Sanctum | |

## Instalación

```bash
# 1) Base de datos (una sola vez). Con XAMPP encendido:
mysql -u root -e "CREATE DATABASE gestor_contratos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

# 2) Backend
cd backend
composer install
cp .env.example .env          # en Windows: copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed

# 3) Frontend
cd ../frontend
npm install
```

### Variables de entorno principales (`backend/.env`)

| Variable | Valor por defecto | Para qué |
|---|---|---|
| `DB_DATABASE` | `gestor_contratos` | base de datos (usuario `root` sin contraseña de XAMPP) |
| `QUEUE_CONNECTION` | `database` | la extracción corre en la cola |
| `MAIL_MAILER` | `log` | los mails de aviso se escriben en `storage/logs/laravel.log` |
| `APP_TIMEZONE` | `America/Argentina/Buenos_Aires` | |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:4200` | orígenes permitidos (separados por coma) |
| `FRONTEND_URL` | `http://localhost:4200` | enlaces de los mails |
| `ANTHROPIC_API_KEY` | vacío | **la carga cada usuario**; sin ella se usa el driver `fake` |
| `AI_MODEL` | `claude-opus-5-5` | ID del modelo de Claude (ver la documentación oficial de Anthropic) |
| `AI_EFFORT` | `medium` | esfuerzo del modelo (`low`…`max`) |
| `AI_FALLBACKS` | `default` | reintento del lado del servidor si el modelo rechaza; vacío para desactivar |
| `ANTHROPIC_VERSION` | `2026-10-21` | versión de la API |
| `AI_PRICE_INPUT_PER_MTOK` / `AI_PRICE_OUTPUT_PER_MTOK` | `4` / `20` | USD por millón de tokens, para estimar costos |
| `UPLOAD_MAX_KB` | `20480` | tamaño máximo de cada PDF (20 MB) |
| `VALIDATE_ALL_THRESHOLD` | `0.85` | umbral por defecto de "Validar todo" |
| `DAILY_ALERTS_TIME` | `08:00` | hora del job diario de avisos |

## Cómo se levanta

Cuatro procesos, cada uno en su terminal:

```bash
# API → http://localhost:8000
cd backend && php artisan serve

# Cola (extracción de texto y de datos)
cd backend && php artisan queue:work --timeout=300

# Scheduler (avisos diarios a las 8:00 y estados automáticos)
cd backend && php artisan schedule:work

# Frontend → http://localhost:4200 (con proxy de /api a :8000)
cd frontend && npx ng serve
```

> **Sin el scheduler corriendo no hay avisos.** Para correr el job a mano: `php artisan contracts:daily-alerts` (acepta `--date=AAAA-MM-DD` para simular otra fecha).

Otros comandos útiles:

```bash
php artisan contracts:samples --out=storage/app/samples   # genera los PDF de ejemplo y sus fixtures
php artisan contracts:fake-extract ruta.pdf --text        # prueba el driver fake sobre un PDF
php artisan contracts:ai-cost                             # costo de IA medido por contrato
```

## Usuarios de demo (solo para uso local)

| Empresa | Email | Contraseña | Rol |
|---|---|---|---|
| Inmobiliaria Austral | `owner@demo.test` | `password` | dueño/a |
| Inmobiliaria Austral | `operador@demo.test` | `password` | operador/a |
| Administración Ejemplo | `owner@ejemplo.test` | `password` | dueño/a (otra empresa, para probar el aislamiento) |

El seed (`php artisan migrate:fresh --seed`) carga, con **datos ficticios** y fechas relativas a hoy:

- los **4 contratos de ejemplo** en PDF (vivienda con IPC cada 4 meses que vence pronto; local comercial en dólares con póliza que vence en 20 días; vivienda con 8 % trimestral sin preaviso —queda *a validar* para mostrar la pantalla de validación—; cochera con ICL semestral y su **adenda** aplicada);
- un **PDF escaneado** que queda en "Requiere carga manual";
- **20 contratos importados por CSV** (sin PDF) con vencimientos, ajustes y preavisos en las próximas semanas, algunos vencidos y uno rescindido.

## Tests

```bash
cd backend && php artisan test        # PHPUnit, SQLite en memoria, sin red
cd frontend && npx ng test --watch=false   # Karma + Chrome headless
cd frontend && npx ng lint
cd backend && ./vendor/bin/pint --test
```

Los tests **no acceden a internet**: `Http::preventStrayRequests()` está activo en todos y el driver `anthropic` se prueba con respuestas simuladas. Los fixtures de los contratos de ejemplo están en `backend/tests/Fixtures/contracts/` (generados con fecha de referencia 15/01/2026; los tests regeneran los PDF con esa fecha).

## Cómo funciona sin IA y cómo activarla

- **Sin IA (por defecto):** cada empresa empieza con la IA desactivada. Se usa el driver `fake`, que extrae con reglas y expresiones regulares (fechas "1 de marzo de 2026" y "01/03/2026", montos `$`/`US$`, plazos, índices, frecuencias, porcentajes, preaviso, depósito, garantía, partes con DNI/CUIT e inmueble), siempre con la cita literal. Los PDF escaneados quedan en "Requiere carga manual" y se cargan desde la pantalla de validación. **Ningún dato sale de la máquina.**
- **Con IA:** poné tu `ANTHROPIC_API_KEY` en `backend/.env` (nunca en archivos versionados), dejá `AI_MODEL` con un modelo vigente y, como dueño/a, activá **Configuración → IA externa**. El driver `anthropic` usa la Messages API por HTTP (cliente de Laravel), pide la salida restringida a un JSON Schema (*structured outputs*) y valida el resultado; si el JSON es inválido reintenta una vez y, si vuelve a fallar, el contrato queda para cargar a mano con el error visible.

### Qué datos se envían al proveedor de IA cuando se activa

- **PDF con texto:** el texto completo de todas las páginas del contrato (incluye nombres, DNI/CUIT, domicilios, montos y cláusulas), con marcadores de página, más las instrucciones y el esquema de campos.
- **PDF escaneado:** el archivo PDF completo (en base64) como documento.
- **No se envían:** usuarios, notas, otros contratos, eventos ni el registro de accesos.
- La API key no se escribe en logs ni en mensajes de error; los logs solo guardan identificadores y métricas (cantidad de campos, tokens).

### Costo aproximado de IA por contrato

**No se midió con la API real**: el proyecto se construyó sin API key (la carga cada usuario). Estimación para los contratos de ejemplo (2 páginas, ~1.000 tokens de texto) con `claude-opus-5-5` a US$ 4 / US$ 20 por millón de tokens:

| Concepto | Tokens aprox. | USD |
|---|---|---|
| Entrada (texto + instrucciones + esquema) | ~4.500 | ~0,018 |
| Salida (JSON con citas + razonamiento a esfuerzo `medium`) | ~2.500 a 4.000 | ~0,05 a 0,08 |
| **Total por contrato** | | **~US$ 0,07 a 0,10** |

Un PDF escaneado cuesta más (cada página se envía como imagen). Para obtener el costo **medido**, después de extraer algunos contratos con IA corré `php artisan contracts:ai-cost`: usa los tokens que la API informa en cada extracción (también quedan en el contrato y en `usage_events`).

## Arquitectura (resumen)

- **API** Laravel bajo `/api/v1`, Sanctum con tokens Bearer, Form Requests, Policies y *global scope* por empresa (`company_id`). Controladores delgados; la lógica está en `app/Services`: `PdfTextExtractor`, `ContractExtractor` (+ `FakeExtractor`, `AnthropicExtractor`), `QuoteVerifier`, `ConsistencyChecker`, `ContractActivator`, `EventGenerator`, `AlertDispatcher`, `RentAdjustmentService`, `CsvImportService`, `ContractWriter`, `SearchService`. Jobs por cola (`ProcessContractDocument`).
- **Datos sensibles:** PDF en `storage/app/private/contracts/{empresa}/{contrato}/` (nunca en `public`), servidos solo por un endpoint autorizado que registra cada vista o descarga (`access_logs`, con la IP como hash). Duplicados por `sha256`. El owner puede eliminar el PDF original y conservar los datos.
- **Dinero:** `DECIMAL(14,2)` en la base y `brick/math` en PHP (cast `DecimalString`); en Angular los montos se formatean como texto, sin `float`.
- **Fechas y avisos:** cálculo determinista a partir de los datos validados; la IA solo extrae.
- **Frontend** Angular standalone con signals, Angular Material, servicios por recurso, interceptor de token, guards por rol y visor pdf.js con resaltado de citas. UI en es-AR (fechas dd/mm/aaaa, `$ 1.234,56` / `US$ 1.234,56`).

## Decisiones (diferencias con SPEC.md)

1. **Laravel 9 en lugar de la última versión:** el PHP de XAMPP es 8.0.15 y Laravel 10+ requiere PHP 8.1+. Recomendación: actualizar XAMPP a PHP 8.2+ y migrar a Laravel 11/12. El código evita sintaxis de PHP 8.1+ (enums, `readonly`, desempaquetado con claves).
2. **Angular 17 en lugar de la última versión:** el Node instalado es 20.11.0 y Angular 18+ pide 20.11.1 o superior.
3. **pdf.js 3.11 en lugar de 4.x:** pdf.js 4 usa *top-level await*, que el build de Angular 17 no admite. Se abre con `isEvalSupported: false` (mitiga el problema de seguridad conocido de esa versión).
4. **Aserciones de partes e inmueble:** cada parte es una aserción `parties[i]` cuyo valor es el objeto completo (rol, nombre, tipo y número de documento) y el inmueble es la aserción `property`. Se valida la parte entera, en lugar de un campo por atributo (`parties[0].full_name`).
5. **"No figura en el contrato"** guarda el campo como validado con valor vacío (así el preaviso puede quedar "no informado"). Para partes e inmueble la acción es "Descartar" (`rejected`).
6. **Adendas:** sus datos se validan como los de un contrato y se aplican al contrato padre al pulsar **"Aplicar adenda"** (no uno por uno). En ese momento se actualiza el padre, se agrega el monto al historial (`reason = addendum`), se deja una nota y se regeneran los eventos. La adenda queda en estado `active` y no aparece en el tablero ni genera eventos propios.
7. **Mails sin datos personales:** como `MAIL_MAILER=log` escribe el contenido de los mails en el log, los avisos por mail solo incluyen el tipo de evento, la fecha, los días que faltan, el número de contrato y un enlace. El detalle (dirección, inquilino) se ve en la notificación interna y en la app.
8. **Avisos atrasados:** si el job no corrió, todas las anticipaciones no enviadas de un evento que todavía no venció se envían juntas, una sola vez, marcadas como "atrasado".
9. **Eventos pasados al activar:** se generan todas las fechas del contrato; las ya pasadas quedan pendientes (vencidas) para que la persona las cierre. En los datos de demo se marcan como hechas.
10. **Rescisión:** descarta los eventos pendientes salvo la devolución del depósito, que se mueve a la fecha de rescisión.
11. **Edición directa del monto** en un contrato vigente se registra en el historial como `manual` desde hoy.
12. **API con `php artisan serve`** (más simple que configurar Apache).
13. **Búsqueda:** índice `FULLTEXT` de MySQL en modo booleano con prefijos (`ICL`, `Pérez`, `mascotas`); en los tests (SQLite) se usa `LIKE`.
14. **Importación CSV** solo para el owner (sección 10.9); las filas válidas se activan automáticamente si tienen los campos críticos completos (columna `activar` = `no` para dejarlas a validar). La plantilla usa `;` como separador (Excel en español) y también acepta `,`.
15. **Plantillas de ejemplo alineadas a la izquierda:** el texto justificado de dompdf no se extrae bien con `smalot/pdfparser`.
16. **Fallback de IA:** se activa por defecto el *fallback* del lado del servidor ante rechazos del modelo (recomendación de Anthropic); se desactiva con `AI_FALLBACKS=` vacío.
17. **Eliminar contratos:** solo el owner y solo si no están vigentes (los vigentes se rescinden).

## Pendientes

- Medir el costo real de IA con una API key y ajustar la estimación de este README.
- Exportación de datos (la acción `export` existe en `access_logs`, pero no hay exportación en el MVP).
- Actualizar PHP y Node para pasar a Laravel 11/12, Angular 19 y pdf.js 4.
- Pruebas end-to-end automatizadas del frontend (hoy hay tests unitarios de servicios y utilidades).
- Edición de anticipaciones por usuario y recordatorios repetidos de eventos vencidos.
- Fuera de alcance según SPEC (sección 15): OCR local, descarga de índices, cobranzas, firma electrónica, portales y alertas por WhatsApp.
