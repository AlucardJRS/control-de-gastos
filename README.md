# Gestor Economico Hogar (PHP + MariaDB)

Aplicacion web para contabilidad domestica con:

- ingresos y gastos manuales
- gastos por grupo (fijos, variables, prestamos, ahorro, otros)
- estadisticas filtrables
- presupuestos mensuales por categoria con alertas de sobre-gasto
- movimientos recurrentes automaticos (nomina, hipoteca, seguros, etc.)
- exportacion de reportes a PDF
- roles (`guest`, `editor`, `admin`)
- MFA TOTP (Google Authenticator o similar)
- cambio obligatorio de clave temporal en primer acceso
- base preparada para integracion bancaria API (PSD2/Open Banking)
- cifrado AES-256-GCM en campos sensibles

## 1) Requisitos

- PHP 8.1+ con extensiones `pdo_mysql`, `openssl`, `mbstring`
- MariaDB 10.6+ recomendado (phpMyAdmin valido)
- Servidor web (Apache recomendado)

## 2) Preparar entorno local

1. Copia `.env.example` a `.env`
2. Edita `.env` con tus datos reales
3. Genera clave de cifrado segura:

```bash
php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
```

4. Importa `sql/schema.sql` en phpMyAdmin

Si ya tenias la version anterior funcionando, aplica ademas:

- `sql/migration_add_budgets_recurring.sql`
- `sql/migration_password_policy_and_force_change.sql`
- `sql/migration_mariadb_compat.sql`

Nota tecnica:

- PDO se conecta a MariaDB usando el driver `pdo_mysql` (DSN `mysql:`), es el comportamiento esperado.

## 3) Ejecutar en local

- Si tu docroot apunta a la carpeta raiz del proyecto, usa:
  - `http://localhost/gestion-gastos/index.php`
- Si apuntas docroot directamente a `public/`, usa:
  - `http://localhost/gestion-gastos/public/`

En el primer acceso, si no hay usuarios, abre `setup.php` para crear el admin:

- `http://localhost/gestion-gastos/public/setup.php`

## 4) Roles

- `guest`: solo lectura (dashboard, movimientos, estadisticas)
- `editor`: lectura + alta de ingresos/gastos + importacion tipo API + presupuestos + recurrentes
- `admin`: control total (usuarios, categorias, seguridad)

## 5) Politica de contrasenas y primer acceso

- minimo 12 caracteres
- al menos 1 minuscula
- al menos 1 mayuscula
- al menos 1 numero
- al menos 2 caracteres especiales

Cuando un usuario se crea con clave temporal o un ADMIN le hace reset, en el primer login se le fuerza a cambiar la clave.

El ADMIN puede:

- crear usuarios
- asignar permisos/roles
- activar/desactivar usuarios
- resetear claves temporales de otros usuarios

En `setup.php` se crea automaticamente un usuario de pruebas ADMIN si no existe:

- email: `admin.pruebas@local.test`
- clave temporal: `AdminPrueba2026$#`
- obligado a cambiar clave en el primer acceso

## 6) Seguridad implementada

- password hashing con Argon2id
- MFA TOTP
- sesion endurecida (`HttpOnly`, `SameSite=Strict`, rotacion de id)
- CSRF tokens en formularios
- prepared statements PDO
- rate limit de login por email+IP
- cabeceras de seguridad (CSP, X-Frame-Options, etc.)
- cifrado en DB para descripcion/comercio/MFA secret/tokens

## 7) Importacion bancaria actual

Mientras no tengas credenciales API, usa `Banco/API` para importar JSON manual.

Ejemplo:

```json
[
  {
    "id": "abc1",
    "date": "2026-05-01",
    "amount": -34.5,
    "description": "Supermercado",
    "merchant": "Mercadona"
  }
]
```

`amount < 0` se toma como gasto, `amount > 0` como ingreso.

## 8) Siguientes mejoras recomendadas

- flujo OAuth2 real con tu banco
- reconciliacion bancaria automatica diaria
- notificaciones de sobre-gasto por categoria
- backups cifrados y auditoria avanzada
