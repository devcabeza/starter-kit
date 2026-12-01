# 📱 Guía de Configuración: Build Móvil con GitHub Actions

## 📋 Tabla de Contenidos

1. [Requisitos Previos](#requisitos-previos)
2. [Configuración del Repositorio](#configuración-del-repositorio)
3. [Secrets de GitHub](#secrets-de-github)
4. [Variables de Entorno](#variables-de-entorno)
5. [Flujo de CI/CD](#flujo-de-cicd)
6. [Generación de APK](#generación-de-apk)
7. [Troubleshooting](#troubleshooting)

---

## Requisitos Previos

Antes de comenzar, asegúrate de tener:

- ✅ Una cuenta de GitHub
- ✅ Acceso de administrador al repositorio
- ✅ Tu aplicación Laravel desplegada en un servidor (para producción)
- ✅ Node.js 22+ instalado localmente (para pruebas)

---

## Configuración del Repositorio

### 1. Clonar el Repositorio

```bash
git clone https://github.com/tu-usuario/starter-kit.git
cd starter-kit
```

### 2. Instalar Dependencias

```bash
npm install
```

### 3. Configurar Variables Locales

```bash
cp .env.example .env
```

Edita el archivo `.env` con tus configuraciones:

```env
# NativePHP Configuration
NATIVEPHP_APP_ID=com.tuempresa.app
NATIVEPHP_APP_VERSION=DEBUG
NATIVEPHP_APP_VERSION_CODE=1
SYNC_BASE_URL=https://app.tuempresa.com
```

---

## Secrets de GitHub

Los **secrets** son variables sensibles que GitHub almacena de forma segura. **Nunca** las subas a Git.

### Cómo Agregar un Secret

1. Ve a tu repositorio en GitHub
2. Haz clic en **Settings** (pestaña superior)
3. En el menú izquierdo, selecciona **Secrets and variables** → **Actions**
4. Haz clic en **New repository secret**
5. Ingresa el **Name** y **Value**
6. Haz clic en **Add secret**

### Secrets Requeridos

| Secret Name | Descripción | Ejemplo |
|-------------|-------------|---------|
| `PRODUCTION_URL` | URL de tu servidor Laravel en producción | `https://app.tuempresa.com` |
| `STAGING_URL` | URL de tu servidor de staging. Si falta, el build de `staging` falla a propósito para que una canary nunca apunte a producción | `https://staging.tuempresa.com` |
| `R2_ACCOUNT_ID` | Account ID de Cloudflare (también acepta el endpoint completo) | `a1b2c3d4e5f6...` |
| `R2_ACCESS_KEY_ID` | Access Key del token API de R2 | `AKIA...` |
| `R2_SECRET_ACCESS_KEY` | Secret Key del token API de R2 | `...` |
| `R2_BUCKET_PRODUCTION` | Bucket de producción | `laravertex-prod` |
| `R2_BUCKET_STAGING` | Bucket de staging (si falta, usa el de producción) | `laravertex-staging` |

### Secret Opcional (enlace público)

| Secret Name | Descripción | Ejemplo |
|-------------|-------------|---------|
| `R2_PUBLIC_URL` | URL pública del bucket de producción. Solo se usa para escribir el enlace de descarga en el resumen del run | `https://downloads.tuempresa.com` |

### Configurar Cloudflare R2

1. En el dashboard de Cloudflare, entra a **R2** y crea los buckets `laravertex-prod` y `laravertex-staging`.
2. En cada bucket, **Settings → Public access → Custom Domains**: conectá un dominio propio (ej. `downloads.tudominio.com`). El subdominio `r2.dev` sirve para probar, pero Cloudflare lo limita por tasa y no lo cachea; no lo uses para distribución real.
3. En **R2 → Manage R2 API Tokens**, crea un token con permiso **Object Read & Write** limitado a esos buckets.
4. Copia `Access Key ID` y `Secret Access Key` a los secrets `R2_ACCESS_KEY_ID` y `R2_SECRET_ACCESS_KEY`.
5. Si usás dominio propio, agregá `R2_PUBLIC_URL` para que el workflow imprima el enlace final.

Los objetos se suben con nombre estable (`laravertex.apk`, `laravertex-canary.apk`), así que el enlace público nunca cambia entre builds.

### Secrets Opcionales (para Release Firmado)

> **El workflow actual no firma.** Compila `assembleDebug` / `bundleDebug` con la keystore de debug, y GitHub Actions genera una nueva en cada runner. Consecuencia: cada compilación sale con una firma distinta y Android rechaza instalar el APK nuevo sobre el anterior (`INSTALL_FAILED_UPDATE_INCOMPATIBLE`). Para distribución real hay que cablear estos secrets y compilar `assembleRelease`.

| Secret Name | Descripción | Cómo Obtenerlo |
|-------------|-------------|----------------|
| `ANDROID_KEYSTORE_BASE64` | Keystore para firmar APK | Ver [Generar Keystore](#generar-keystore-para-android) |
| `ANDROID_KEYSTORE_PASSWORD` | Password del keystore | Lo defines al crear el keystore |
| `ANDROID_KEY_ALIAS` | Alias de la clave | Lo defines al crear el keystore |
| `ANDROID_KEY_PASSWORD` | Password de la clave | Lo defines al crear el keystore |

---

## Variables de Entorno

### Variables de NativePHP (`.env`)

Estas variables configuran el runtime móvil y el servidor remoto de sincronización:

```env
# Identificación y versionado de la app
NATIVEPHP_APP_ID=com.tuempresa.app              # ID único de la app
NATIVEPHP_APP_VERSION=1.0.0                     # Versión visible (usar DEBUG en desarrollo)
NATIVEPHP_APP_VERSION_CODE=1                    # Build number interno (sube en cada release)

# Servidor remoto para sync y auth offline-first
APP_URL=https://app.tuempresa.com
SYNC_BASE_URL=https://app.tuempresa.com         # URL base de /api/v1/sync/* y /api/v1/auth/*
```

### Variables de GitHub Actions

Estas variables se definen en el workflow (no en secrets):

| Variable | Valor | Descripción |
|----------|-------|-------------|
| `ANDROID_PACKAGE_NAME` | `com.tuempresa.app` | `applicationId` de producción; el workflow resuelve el de cada entorno |
| `APP_NAME` | `MiApp` | Nombre de la app |

---

## Flujo de CI/CD

### Diagrama del Flujo

```
Push a main/staging, tag o ejecución manual
        ↓
GitHub Actions resuelve el entorno (production | staging)
        ↓
┌──────────────────────────────────────────────┐
│  1. Checkout del código                      │
│  2. Resolver entorno (URL, appId, nombres)   │
│  3. Setup PHP 8.4 + Composer install         │
│  4. Setup Node.js 22 + npm ci                │
│  5. Configurar .env (NativePHP + SYNC_BASE_URL) │
│  6. npm run build (Vite → dist)              │
│  7. Setup Java 21 + Android SDK              │
│  8. php artisan native:install android       │
│  9. native:package + gradlew bundleDebug     │
│ 10. Upload artifacts (GitHub Actions)        │
│ 11. Upload APK/AAB a Cloudflare R2           │
└──────────────────────────────────────────────┘
        ↓
APK público en el bucket R2 del entorno
```

### Triggers del Workflow

El workflow se ejecuta automáticamente cuando:

| Evento | Entorno | Acción |
|--------|---------|--------|
| `push` a `main` | production | Build + subida a R2 (`laravertex.apk`) |
| `push` a `staging` | staging | Build canary + subida a R2 (`laravertex-canary.apk`) |
| Tag `v*.*.*` | production | Build + R2 + copia versionada (`laravertex-v1.0.1.apk`) + iOS |
| `workflow_dispatch` | input `target_env` | Build manual del entorno elegido |

La rama `dev` no genera builds. Cada entorno tiene su propio `applicationId`, así que la canary y la de producción se instalan en paralelo en el mismo dispositivo.

---

## Generación de APK

### Distribución vía Cloudflare R2

Los binarios se publican en un bucket de Cloudflare R2 para que la descarga sea pública aunque el repositorio sea privado. GitHub Releases ya no distribuye el APK.

1. **Producción (`main`)**:
   - Cada push o merge a `main` compila el APK de producción (`com.laravertex.app`) y lo sube como `laravertex.apk`.
   - El nombre es estable, así que el enlace público siempre sirve la última compilación.

2. **Staging (`staging`)**:
   - Cada push a `staging` compila la canary (`com.laravertex.app.canary`) y la sube como `laravertex-canary.apk`.
   - Al usar otro `applicationId`, convive instalada junto a la de producción.

3. **Versiones (Git Tags)**:
   - Cuando quieras publicar una versión formal numerada (ej. `v1.0.1`):
     ```bash
     git tag -a v1.0.1 -m "Release v1.0.1"
     git push origin v1.0.1
     ```
   - Además del nombre estable, sube copias versionadas `laravertex-v1.0.1.apk` y `laravertex-v1.0.1.aab`.
   - `versionName` y `versionCode` se generan con el número de run; en staging se agrega el sufijo `-canary`.

4. **Disponibilidad de los Archivos**:
   - **En tu Web**: el botón *"Descargar APK"* lee `APK_DOWNLOAD_URL` del `.env`. Apuntalo a `{R2_PUBLIC_URL}/laravertex.apk`.
   - **En R2**: `{R2_PUBLIC_URL}/laravertex.apk` (producción) y `{R2_PUBLIC_URL}/laravertex-canary.apk` (staging).
   - **En GitHub Actions Artifacts**: historial de compilaciones, retenido 30 días y solo visible para miembros del repo.

---

## Generar Keystore para Android

Si quieres firmar tus APK para producción:

### 1. Generar el Keystore

```bash
keytool -genkey -v \
  -keystore mi-app.keystore \
  -alias mi-app \
  -keyalg RSA \
  -keysize 2048 \
  -validity 10000
```

### 2. Convertir a Base64

```bash
# Linux
base64 -w0 mi-app.keystore > keystore.b64

# macOS
base64 -i mi-app.keystore | tr -d '\n'
```

### 3. Agregar como Secret en GitHub

- **Name**: `ANDROID_KEYSTORE_BASE64`
- **Value**: El resultado del comando anterior

### 4. Agregar otros Secrets

- `ANDROID_KEYSTORE_PASSWORD`: Password del keystore
- `ANDROID_KEY_ALIAS`: `mi-app` (el alias que definiste)
- `ANDROID_KEY_PASSWORD`: Password de la clave

---

## Estructura de Archivos

```
starter-kit/
├── .github/
│   └── workflows/
│       └── build-mobile.yml    # Workflow de CI/CD
├── config/
│   ├── nativephp.php           # Configuración de NativePHP Mobile
│   ├── mobile.php              # URL pública de descarga del APK
│   └── services.php            # URL remota de sync (services.sync.base_url)
├── docs/
│   ├── MOBILE_BUILD_SETUP.md   # Este archivo
│   └── OFFLINE_SYNC.md         # Arquitectura offline-first y sync
└── .env.example                # Template de variables
```

---

## Comandos Útiles

### Desarrollo Local

```bash
# Build web assets (siempre antes de empaquetar o correr en emulador)
npm run build

# Instalar runtime Android de NativePHP (primera vez)
php artisan native:install android

# Ejecutar en emulador o dispositivo conectado
php artisan native:run --build=debug

# Empaquetar APK de distribución
php artisan native:package android --build=debug
```

### GitHub CLI

```bash
# Ver workflows
gh run list

# Ver logs de un workflow
gh run view {run-id} --log

# Descargar artifacts
gh run download {run-id}
```

---

## Troubleshooting

### Error: "PRODUCTION_URL is not set" o "STAGING_URL is not set"

**Causa**: No se ha configurado el secret `PRODUCTION_URL` (producción) o `STAGING_URL` (staging) en GitHub.

**Solución**:
1. Ve a Settings → Secrets → Actions
2. Agrega `PRODUCTION_URL` y `STAGING_URL` con las URLs de cada servidor

### Error: "No R2 bucket configured for 'staging'"

**Causa**: Faltan `R2_BUCKET_STAGING` / `R2_BUCKET_PRODUCTION`.

**Solución**: Crealos en Cloudflare R2 y agregalos como secrets. Si faltan `R2_ACCOUNT_ID`, `R2_ACCESS_KEY_ID` o `R2_SECRET_ACCESS_KEY`, el paso se salta con un warning en vez de fallar.

### Error: "App not installed" al actualizar el APK

**Causa**: Cada run firma con una keystore de debug distinta, así que Android no reconoce la actualización como la misma app.

**Solución**: Configurá una keystore de release estable (ver [Generar Keystore](#generar-keystore-para-android)) y cambiá `assembleDebug` por `assembleRelease` en el workflow.

### Error: "No se conecta al servidor remoto de sync"

**Causa**: `SYNC_BASE_URL` (o `APP_URL`) no apunta a tu servidor Laravel remoto en el build móvil.

**Solución**:
1. Verifica que `PRODUCTION_URL` / `STAGING_URL` esté configurado en los secrets de GitHub
2. En local, define `SYNC_BASE_URL` en `.env` apuntando al backend remoto

### Error: "Build failed in gradlew"

**Causa**: Problemas con la configuración de Android SDK o versión de Java.

**Solución**:
1. Verifica que Java 21 (Temurin) esté configurado (`NATIVEPHP_GRADLE_PATH` en local)
2. Revisa los logs del workflow para errores específicos

---

## Recursos Adicionales

- [Documentación de NativePHP Mobile](https://nativephp.com/docs/mobile)
- [Guía de Sincronización Offline-First](./OFFLINE_SYNC.md)
- [GitHub Actions Documentation](https://docs.github.com/en/actions)
- [Android Developer Guide](https://developer.android.com/guide)

---

## Soporte

Si tienes problemas:

1. Revisa los [Troubleshooting](#troubleshooting)
2. Consulta la [documentación de NativePHP Mobile](https://nativephp.com/docs/mobile)
3. Abre un issue en el repositorio

---

**Última actualización**: 2026-12-01
