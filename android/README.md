# Cauce para Android (Rust + Tauri 2)

Envoltura ligera hacia la plataforma web: una pantalla local (`ui/index.html`) revisa
`GET /app/android/version.json`, ofrece actualizar si hay una versión mayor y luego abre el sitio en
el WebView pasando por `/app/android/entrar?v=…&id=…` (cookie `cauce_android` con la versión
instalada → tabla `dispositivos_android`, visible para admin en Ajustes → Android).

Desde 1.0.3 la actualización se hace **dentro de la app**: el puente nativo
`CauceActualizador` descarga el APK, verifica su SHA-256, paquete, `versionCode` y firma, y abre el
instalador de Android. El sistema siempre muestra su confirmación; no se puede omitir sin
device-owner/MDM o Play Store. La sesión y los datos se conservan porque Android actualiza la app
sin borrar sus datos.

> La primera actualización desde 1.0.2 todavía usa el flujo viejo (navegador y notificación),
> porque ese APK no contiene el actualizador nativo. A partir de 1.0.3 las siguientes ya son
> dentro de la app.

## Requisitos (ya instalados en este equipo)
Rust + `rustup target add aarch64-linux-android`, `cargo install tauri-cli --version "^2"`,
Android SDK (`~/Android/Sdk`), NDK 27, JDK 17.

## Compilar y publicar
1. Sube `"version"` en `src-tauri/tauri.conf.json` (Android exige un número mayor para actualizar).
2. `./compilar.sh` → `dist/cauce-android_X.Y.Z.apk` firmado (arm64). `--instalar` lo instala por ADB.
3. En el servidor (o en el pod): `php bin/publicar_android.php <apk> X.Y.Z "notas"`. Copia el APK a
   `storage/android/` (volumen persistente) y lo registra en `app_android_versiones`.

**Llave de firma:** `~/.config/cauce-android/` (fuera del repo y fuera de la imagen Docker:
`android/` está en `.dockerignore`). Respáldala: sin ella no se pueden publicar actualizaciones
que se instalen sobre la app existente.

## Desarrollo en el teléfono
`adb connect IP:PUERTO`, `./compilar.sh --instalar`. Para probar contra el servidor local
(`php -S 127.0.0.1:8011 -t public public/router.php`): `adb reverse tcp:8011 tcp:8011` y en la app
«Cambiar servidor» → `http://localhost:8011` (HTTP plano solo hacia localhost; todo lo demás exige HTTPS).

## Pruebas
`cargo test --manifest-path src-tauri/pruebas/Cargo.toml` prueba `src/politica.rs` (validación del
servidor, política de navegación y descarga de actualizaciones) sin compilar Tauri ni WebKit.

Para probar la actualización interna sin publicar en producción:
1. Sirve el sitio local: `php -S 127.0.0.1:8011 -t public public/router.php` y `adb reverse tcp:8011 tcp:8011`.
2. Compila la versión base con `CAUCE_SERVIDOR=http://localhost:8011 ./compilar.sh` → `…-prueba.apk`.
3. Sube la versión en `tauri.conf.json`, compila otra vez con `CAUCE_SERVIDOR=http://localhost:8011`
   y publícala en la base local con `php bin/publicar_android.php <apk> <versión> "prueba"`.
4. Instala la base, abre la app, toca «Actualizar ahora» y confirma la instalación en Android.
   Si Android pide permitir instalar apps desde Cauce, la app abre los Ajustes y continúa al volver.

En el servidor de producción, el APK y la versión se publican igual que antes con
`bin/publicar_android.php`; el actualizador solo consume `/app/android/version.json` y
`/app/android/descargar`.

## Qué hace el código nativo
- `src-tauri/src/lib.rs`: ventana con política de navegación (solo el servidor elegido dentro de la
  app; mapas, WhatsApp, tel:, mailto: y sitios externos se abren con la app del sistema, desde otro
  hilo) y comandos `fijar_servidor` y `abrir_actualizacion`. Las páginas del servidor no tienen
  acceso a Rust (`capabilities/default.json`: `local: true`, solo `core:app:allow-version`).
- `gen/android/.../ActualizadorAndroid.kt`: puente `CauceActualizador` para la pantalla local.
  Descarga en caché privada, verifica SHA-256, paquete, versión y firma, pide el permiso de
  «instalar apps desconocidas» si hace falta y abre el instalador con `FileProvider`. Solo atiende
  llamadas desde `tauri.localhost`; las páginas del servidor no pueden iniciar una instalación.
- `gen/android/.../MainActivity.kt`: márgenes de borde a borde (Android 15+), registro del
  actualizador y descargas (PDF/Excel/CSV) al gestor de descargas con la cookie de sesión.
- `gen/android/app/build.gradle.kts`: firma de publicación; `res/xml/network_security_config.xml`.

## Ícono
`src-tauri/icons/fuente.png` sale de `public/assets/img/icon-source.png` con margen para el ícono
adaptativo. Para regenerarlo: `cd src-tauri && cargo tauri icon icons/fuente.png` y devuelve
`ic_launcher_background` a `#137A66` (el comando lo reescribe en blanco).
