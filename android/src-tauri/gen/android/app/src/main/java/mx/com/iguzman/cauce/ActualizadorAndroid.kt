package mx.com.iguzman.cauce

import android.annotation.SuppressLint
import android.content.ClipData
import android.content.Intent
import android.content.pm.PackageInfo
import android.content.pm.PackageManager
import android.content.pm.Signature
import android.net.Uri
import android.os.Build
import android.provider.Settings
import android.webkit.JavascriptInterface
import android.webkit.WebView
import androidx.core.content.FileProvider
import org.json.JSONObject
import java.io.BufferedOutputStream
import java.io.File
import java.io.FileOutputStream
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL
import java.security.MessageDigest
import java.util.concurrent.Executors
import java.util.concurrent.atomic.AtomicBoolean

/**
 * Actualizador de la app Android.
 *
 * La pantalla local (`tauri.localhost`) llama a este puente para descargar el
 * APK publicado en el servidor de confianza, verificarlo e iniciar el
 * instalador de Android. Las páginas del servidor NO pueden usar los métodos
 * de descarga/instalación: se exige que la URL actual del WebView sea la
 * pantalla local. Además, el APK debe tener el mismo paquete, un versionCode
 * mayor y la misma firma que la app instalada; así un servidor comprometido no
 * puede instalar otra aplicación.
 *
 * Android siempre muestra su propia confirmación de instalación para una app
 * normal. Este puente solo elimina la descarga manual y el paso por el
 * navegador; la confirmación del sistema no se puede omitir.
 */
class ActualizadorAndroid(
    private val activity: MainActivity,
    private val webView: WebView,
) {
    private companion object {
        const val RUTA_DESCARGA = "/app/android/descargar"
        val VERSION = Regex("^\\d{1,3}\\.\\d{1,3}\\.\\d{1,3}$")
        val SHA256 = Regex("^[0-9a-fA-F]{64}$")
    }

    private data class Pendiente(
        val url: String,
        val sha256: String,
        val version: String,
        var archivo: File? = null,
    )

    private val hilo = Executors.newSingleThreadExecutor { tarea ->
        Thread(tarea, "cauce-actualizador").apply { isDaemon = true }
    }
    private val ocupado = AtomicBoolean(false)
    @Volatile private var pendiente: Pendiente? = null
    @Volatile private var esperandoPermiso = false

    private val versionActual: String by lazy {
        try {
            activity.packageManager.getPackageInfo(activity.packageName, 0).versionName ?: "0.0.0"
        } catch (e: Exception) {
            "0.0.0"
        }
    }

    /** La app solo permite actualizar desde su pantalla local, nunca desde una página remota. */
    @JavascriptInterface
    fun descargar(url: String?, sha256: String?, version: String?): String {
        return try {
            if (url == null || sha256 == null || version == null) {
                return "La información de la actualización está incompleta."
            }

            if (urlValida(url) == null) {
                return "La dirección de descarga no es válida."
            }

            if (!SHA256.matches(sha256)) {
                return "La huella del archivo no es válida."
            }

            if (!VERSION.matches(version)) {
                return "La versión publicada no es válida."
            }

            if (!ocupado.compareAndSet(false, true)) {
                return "Ya hay una actualización en curso."
            }

            val trabajo = Pendiente(url, sha256.lowercase(), version)

            // WebView.getUrl() debe consultarse en el hilo de la interfaz.
            webView.post {
                try {
                    if (!desdePantallaLocal()) {
                        ocupado.set(false)
                        emitir(
                            "error",
                            JSONObject().put("mensaje", "La actualización solo se puede iniciar desde la pantalla de inicio de Cauce.")
                        )
                        return@post
                    }

                    pendiente = trabajo
                    esperandoPermiso = false
                    emitir("descargando", JSONObject().put("recibido", 0L).put("total", 0L))

                    hilo.execute {
                        try {
                            descargarYPreparar(trabajo)
                        } catch (e: Exception) {
                            limpiarParte(trabajo)
                            emitir("error", JSONObject().put("mensaje", mensaje(e)))
                        } finally {
                            ocupado.set(false)
                        }
                    }
                } catch (e: Exception) {
                    ocupado.set(false)
                    emitir("error", JSONObject().put("mensaje", mensaje(e)))
                }
            }

            "iniciado"
        } catch (e: Exception) {
            ocupado.set(false)
            "No se pudo iniciar la actualización: ${mensaje(e)}"
        }
    }

    /** Abre los Ajustes de Android para permitir instalar apps desde Cauce. */
    @JavascriptInterface
    fun permiso(): String {
        return try {
            if (puedeInstalar()) {
                return "concedido"
            }

            if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) {
                return "concedido"
            }

            esperandoPermiso = true

            // WebView.getUrl() debe consultarse en el hilo de la interfaz.
            webView.post {
                try {
                    if (!desdePantallaLocal()) {
                        esperandoPermiso = false
                        emitir(
                            "error",
                            JSONObject().put("mensaje", "La actualización solo se puede iniciar desde la pantalla de inicio de Cauce.")
                        )
                        return@post
                    }

                    val intent = Intent(
                        Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES,
                        Uri.parse("package:${activity.packageName}")
                    )
                    activity.startActivity(intent)
                } catch (e: Exception) {
                    emitir("error", JSONObject().put("mensaje", "No se pudo abrir Ajustes: ${mensaje(e)}"))
                }
            }

            "abierto"
        } catch (e: Exception) {
            esperandoPermiso = false
            "No se pudo abrir Ajustes: ${mensaje(e)}"
        }
    }

    /** Reintenta la instalación o la descarga después de conceder el permiso. */
    @JavascriptInterface
    fun reintentar(): String {
        return try {
            val trabajo = pendiente ?: return "No hay una actualización pendiente."

            // WebView.getUrl() debe consultarse en el hilo de la interfaz.
            webView.post {
                try {
                    if (!desdePantallaLocal()) {
                        emitir(
                            "error",
                            JSONObject().put("mensaje", "La actualización solo se puede iniciar desde la pantalla de inicio de Cauce.")
                        )
                        return@post
                    }

                    if (!puedeInstalar()) {
                        esperandoPermiso = true
                        emitir("permiso")
                        return@post
                    }

                    esperandoPermiso = false
                    val archivo = trabajo.archivo

                    if (archivo != null && archivo.isFile) {
                        if (!ocupado.compareAndSet(false, true)) {
                            emitir("error", JSONObject().put("mensaje", "Ya hay una actualización en curso."))
                            return@post
                        }

                        hilo.execute {
                            try {
                                verificarApk(archivo, trabajo.version)
                                instalar(archivo)
                            } catch (e: Exception) {
                                emitir("error", JSONObject().put("mensaje", mensaje(e)))
                            } finally {
                                ocupado.set(false)
                            }
                        }
                        return@post
                    }

                    if (!ocupado.compareAndSet(false, true)) {
                        emitir("error", JSONObject().put("mensaje", "Ya hay una actualización en curso."))
                        return@post
                    }

                    emitir("descargando", JSONObject().put("recibido", 0L).put("total", 0L))
                    hilo.execute {
                        try {
                            descargarYPreparar(trabajo)
                        } catch (e: Exception) {
                            limpiarParte(trabajo)
                            emitir("error", JSONObject().put("mensaje", mensaje(e)))
                        } finally {
                            ocupado.set(false)
                        }
                    }
                } catch (e: Exception) {
                    emitir("error", JSONObject().put("mensaje", mensaje(e)))
                }
            }

            "iniciado"
        } catch (e: Exception) {
            "No se pudo reintentar: ${mensaje(e)}"
        }
    }

    /** Estado que la pantalla local puede mostrar sin iniciar nada. */
    @JavascriptInterface
    fun estado(): String {
        return try {
            val json = JSONObject()
            json.put("version", versionActual)
            json.put("puedeInstalar", puedeInstalar())
            json.toString()
        } catch (e: Exception) {
            JSONObject().put("version", versionActual).put("puedeInstalar", false).toString()
        }
    }

    /**
     * La actividad vuelve al frente (por ejemplo, después de conceder el
     * permiso de instalar apps desconocidas). Si ya hay un APK verificado,
     * abre el instalador automáticamente.
     */
    fun alVolver() {
        if (!esperandoPermiso || !puedeInstalar()) {
            return
        }

        val trabajo = pendiente ?: return
        val archivo = trabajo.archivo ?: return

        if (!archivo.isFile) {
            return
        }

        esperandoPermiso = false

        if (!ocupado.compareAndSet(false, true)) {
            return
        }

        hilo.execute {
            try {
                verificarApk(archivo, trabajo.version)
                instalar(archivo)
            } catch (e: Exception) {
                emitir("error", JSONObject().put("mensaje", mensaje(e)))
            } finally {
                ocupado.set(false)
            }
        }
    }

    fun cerrar() {
        hilo.shutdownNow()
    }

    private fun descargarYPreparar(trabajo: Pendiente) {
        val carpeta = File(activity.cacheDir, "actualizaciones")

        if (!carpeta.exists() && !carpeta.mkdirs()) {
            throw IOException("No se pudo preparar la carpeta de descarga.")
        }

        limpiarCarpeta(carpeta)

        val parte = File(carpeta, "cauce-${trabajo.version}.apk.part")
        val apk = File(carpeta, "cauce-${trabajo.version}.apk")

        try {
            descargarArchivo(trabajo.url, parte, trabajo.sha256)
        } catch (e: Exception) {
            parte.delete()
            throw e
        }

        if (!parte.isFile || parte.length() <= 0L) {
            parte.delete()
            throw IOException("El archivo descargado está vacío.")
        }

        if (apk.exists() && !apk.delete()) {
            parte.delete()
            throw IOException("No se pudo reemplazar la actualización anterior.")
        }

        if (!parte.renameTo(apk)) {
            parte.delete()
            throw IOException("No se pudo preparar el instalador.")
        }

        emitir("verificando")

        verificarApk(apk, trabajo.version)
        trabajo.archivo = apk

        if (!puedeInstalar()) {
            esperandoPermiso = true
            emitir("permiso")
            return
        }

        instalar(apk)
    }

    private fun descargarArchivo(url: String, destino: File, shaEsperado: String) {
        val conexion = (URL(url).openConnection() as HttpURLConnection).apply {
            connectTimeout = 15000
            readTimeout = 30000
            instanceFollowRedirects = true
            setRequestProperty("Accept", "application/vnd.android.package-archive")
            setRequestProperty("User-Agent", "Cauce/$versionActual")
        }

        try {
            val codigo = conexion.responseCode

            if (codigo != HttpURLConnection.HTTP_OK) {
                throw IOException("El servidor respondió con error $codigo.")
            }

            val total = conexion.contentLengthLong
            val digest = MessageDigest.getInstance("SHA-256")
            var recibido = 0L
            var ultimoAviso = 0L

            conexion.inputStream.use { entrada ->
                BufferedOutputStream(FileOutputStream(destino)).use { salida ->
                    val buffer = ByteArray(64 * 1024)

                    while (true) {
                        val leido = entrada.read(buffer)

                        if (leido < 0) {
                            break
                        }

                        salida.write(buffer, 0, leido)
                        digest.update(buffer, 0, leido)
                        recibido += leido

                        val ahora = System.currentTimeMillis()
                        val completo = total > 0L && recibido >= total

                        if (completo || ahora - ultimoAviso >= 150L) {
                            ultimoAviso = ahora
                            emitir(
                                "descargando",
                                JSONObject().put("recibido", recibido).put("total", total)
                            )
                        }
                    }
                }
            }

            if (total > 0L && recibido != total) {
                throw IOException("La descarga quedó incompleta. Inténtalo de nuevo.")
            }

            val huella = digest.digest().joinToString("") { byte -> "%02x".format(byte.toInt() and 0xff) }

            if (!huella.equals(shaEsperado, ignoreCase = true)) {
                throw IOException("El archivo descargado no coincide con el publicado. No se instalará.")
            }
        } finally {
            conexion.disconnect()
        }
    }

    private fun verificarApk(archivo: File, version: String) {
        val gestor = activity.packageManager
        val flags = flagsPaquete()
        val infoArchivo = gestor.getPackageArchiveInfo(archivo.absolutePath, flags)
            ?: throw IOException("El archivo descargado no es un APK válido.")

        if (infoArchivo.packageName != activity.packageName) {
            throw IOException("El APK pertenece a otra aplicación. No se instalará.")
        }

        if ((infoArchivo.versionName ?: "") != version) {
            throw IOException("La versión del APK no coincide con la publicada. No se instalará.")
        }

        val infoActual = gestor.getPackageInfo(activity.packageName, flags)

        if (versionCode(infoArchivo) <= versionCode(infoActual)) {
            throw IOException("La versión descargada no es más nueva que la instalada.")
        }

        val firmasArchivo = huellasFirma(infoArchivo)
        val firmasActuales = huellasFirma(infoActual)

        if (firmasArchivo.isEmpty() || firmasActuales.isEmpty() || firmasArchivo != firmasActuales) {
            throw IOException("La firma del APK no coincide con la app instalada. No se instalará.")
        }
    }

    private fun instalar(archivo: File) {
        val uri = FileProvider.getUriForFile(
            activity,
            "${activity.packageName}.fileprovider",
            archivo
        )

        val intent = Intent(Intent.ACTION_VIEW).apply {
            setDataAndType(uri, "application/vnd.android.package-archive")
            addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
            addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            clipData = ClipData.newRawUri("Cauce", uri)
        }

        activity.runOnUiThread {
            try {
                activity.startActivity(intent)
                emitir("instalando")
            } catch (e: Exception) {
                emitir(
                    "error",
                    JSONObject().put(
                        "mensaje",
                        "Android no pudo abrir el instalador: ${mensaje(e)}. Vuelve a intentarlo."
                    )
                )
            }
        }
    }

    private fun emitir(estado: String, extra: JSONObject? = null) {
        if (activity.isFinishing || activity.isDestroyed) {
            return
        }

        val payload = JSONObject()
        payload.put("estado", estado)

        if (extra != null) {
            val claves = extra.keys()

            while (claves.hasNext()) {
                val clave = claves.next()
                payload.put(clave, extra.get(clave))
            }
        }

        val script = "window.__cauceActualizacion && window.__cauceActualizacion(${JSONObject.quote(payload.toString())});"

        webView.post {
            try {
                webView.evaluateJavascript(script, null)
            } catch (e: Exception) {
                // La pantalla local ya no está disponible; no hay nada que avisar.
            }
        }
    }

    private fun desdePantallaLocal(): Boolean {
        val actual = webView.url ?: return false
        val uri = Uri.parse(actual)

        return (uri.scheme == "http" || uri.scheme == "https") && uri.host == "tauri.localhost"
    }

    private fun urlValida(texto: String): Uri? {
        val uri = try {
            Uri.parse(texto)
        } catch (e: Exception) {
            return null
        }

        val esquema = uri.scheme?.lowercase() ?: return null
        val host = uri.host?.lowercase() ?: return null
        val seguro = esquema == "https" || (esquema == "http" && (host == "localhost" || host == "127.0.0.1"))

        if (!seguro || uri.path != RUTA_DESCARGA || uri.userInfo != null || uri.query != null || uri.fragment != null) {
            return null
        }

        return uri
    }

    private fun puedeInstalar(): Boolean {
        return Build.VERSION.SDK_INT < Build.VERSION_CODES.O
            || activity.packageManager.canRequestPackageInstalls()
    }

    private fun flagsPaquete(): Int {
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
            PackageManager.GET_SIGNING_CERTIFICATES
        } else {
            @Suppress("DEPRECATION")
            PackageManager.GET_SIGNATURES
        }
    }

    private fun versionCode(info: PackageInfo): Long {
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
            info.longVersionCode
        } else {
            @Suppress("DEPRECATION")
            info.versionCode.toLong()
        }
    }

    @SuppressLint("PackageManagerGetSignatures")
    private fun huellasFirma(info: PackageInfo): Set<String> {
        val firmas: Array<Signature>? = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
            info.signingInfo?.apkContentsSigners
        } else {
            @Suppress("DEPRECATION")
            info.signatures
        }

        return firmas?.map { firma ->
            MessageDigest.getInstance("SHA-256")
                .digest(firma.toByteArray())
                .joinToString("") { byte -> "%02x".format(byte.toInt() and 0xff) }
        }?.toSet() ?: emptySet()
    }

    private fun limpiarCarpeta(carpeta: File) {
        carpeta.listFiles()?.forEach { archivo ->
            if (archivo.isFile && (archivo.name.endsWith(".apk") || archivo.name.endsWith(".part"))) {
                archivo.delete()
            }
        }
    }

    private fun limpiarParte(trabajo: Pendiente) {
        val carpeta = File(activity.cacheDir, "actualizaciones")
        File(carpeta, "cauce-${trabajo.version}.apk.part").delete()
        File(carpeta, "cauce-${trabajo.version}.apk").delete()
    }

    private fun mensaje(e: Exception): String {
        val texto = e.message?.trim().orEmpty()
        return if (texto.isEmpty()) "No se pudo actualizar." else texto
    }
}
