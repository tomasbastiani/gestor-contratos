# CLAUDE.md — Gestor de Contratos de Alquiler

Instrucciones para el agente que construye y mantiene esta app.

## Antes de empezar
- Leé `SPEC.md` completo. Es la fuente de verdad del proyecto.
- Al crear el repositorio en `C:\xampp\htdocs\gestor-contratos\`, copiá `SPEC.md` y este `CLAUDE.md` a la raíz del repo.

## Reglas
- **No usar Thalamus Core, el SDK de Thalamus, el MCP `thalamus-docs` ni `doc.thalamus.global`.** Este proyecto no tiene ninguna integración con Thalamus. Si encontrás documentos del brainstorm que digan lo contrario, ignoralos.
- **Cita obligatoria y verificada** para cada dato extraído. Si no se encuentra en el documento, se marca y baja la confianza.
- **Solo los datos validados por una persona generan eventos y avisos.** Un contrato no se activa sin sus campos críticos validados.
- **Fechas, ajustes y montos se calculan de forma determinista.** La IA solo extrae. Dinero con `DECIMAL` y `brick/math` o `bcmath`, nunca `float`.
- **No codificar reglas legales** ni dar asesoramiento legal; mostrar el aviso correspondiente.
- **Datos sensibles:** PDFs en disco privado, acceso por endpoint autorizado con registro; nada de datos personales en logs ni en URLs.
- **IA externa opcional y desactivada por defecto** en cada empresa. La app funciona completa con el driver `fake`. La API key la carga el usuario en `.env`: no la pidas por chat, no la escribas en archivos versionados ni la muestres en logs. El modelo va en `AI_MODEL`: consultá la documentación oficial de Anthropic (incluido el soporte de PDFs) y no lo hardcodees.
- **Los datos de ejemplo son ficticios** (nombres, DNI, CUIT y direcciones inventados).
- **Los tests no acceden a internet.**
- Trabajá solo dentro de `C:\xampp\htdocs\gestor-contratos\` y en la base `gestor_contratos` (y `gestor_contratos_test` si hace falta). No modifiques otras bases ni otras carpetas de `htdocs`.
- Seguí las etapas de `SPEC.md` (sección 12) sin pedir confirmación entre etapas. Un commit por etapa, con un mensaje claro en español.
- Preguntá solo si estás bloqueado (MySQL/Apache apagados, versión de PHP o Node incompatible, faltan Composer, npm o extensiones). Si es MySQL, pedile al usuario que encienda XAMPP.
- Si tomás una decisión distinta a la de `SPEC.md`, documentala en el README (sección "Decisiones").

## Convenciones
- Código, tablas y variables en inglés; textos de la interfaz en español (es-AR), con fechas dd/mm/aaaa y moneda `$ 1.234,56` / `US$ 1.234,56`.
- Backend: Controllers delgados, Form Requests, Policies; la lógica en Services (`PdfTextExtractor`, `ContractExtractor` + drivers, `QuoteVerifier`, `ConsistencyChecker`, `ContractActivator`, `EventGenerator`, `AlertDispatcher`, `RentAdjustmentService`, `CsvImportService`); trabajos pesados en Jobs por cola.
- Frontend: componentes standalone, signals, servicios por recurso, interceptor de token, guards por rol, Angular Material, visor de PDF con resaltado.
- Formato: `./vendor/bin/pint` en PHP y ESLint en Angular antes de cada commit.

## Comandos útiles
```
# backend (PHP 8.0 de XAMPP, Laravel 9)
cd backend
php artisan serve                       # API en http://localhost:8000
php artisan queue:work --timeout=300    # extracción (cola database)
php artisan schedule:work               # avisos diarios 8:00
php artisan test                        # SQLite en memoria, sin red
php artisan migrate:fresh --seed        # datos de demo
php artisan contracts:daily-alerts      # avisos a mano (--date=AAAA-MM-DD)
php artisan contracts:samples           # PDF de ejemplo + fixtures
php artisan contracts:ai-cost           # costo de IA medido
./vendor/bin/pint

# frontend (Node 20.11, Angular 17)
cd frontend
npx ng serve                            # http://localhost:4200 con proxy /api
npx ng test --watch=false               # requiere Chrome (CHROME_BIN)
npx ng lint
```

## Definición de terminado (por etapa)
- La funcionalidad de la etapa anda de punta a punta en local.
- Hay tests para la lógica nueva y todos los tests pasan sin red.
- Los 4 contratos de ejemplo se extraen según sus fixtures.
- Sin errores en la consola del navegador ni en `storage/logs`.
- Commit hecho.
