package mx.com.iguzman.cauce

import android.app.DownloadManager
import android.content.res.Configuration
import android.graphics.Color
import android.net.Uri
import android.os.Bundle
import android.os.Environment
import android.view.View
import android.webkit.CookieManager
import android.webkit.URLUtil
import android.webkit.WebView
import android.widget.Toast
import androidx.activity.enableEdgeToEdge
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.webkit.WebSettingsCompat
import androidx.webkit.WebViewFeature

/**
 * Actividad principal de Cauce.
 *  • Android 15+ dibuja de borde a borde: la plataforma web no reserva espacio para la barra de
 *    estado ni la de navegación, así que el contenedor del WebView recibe esos márgenes.
 *  • Las descargas (PDF, Excel, CSV, ZIP) del sitio pasan al gestor de descargas de Android con
 *    la cookie de sesión, porque el WebView por sí solo las ignora.
 *  • Llaves de acceso (huella o rostro): el WebView no expone WebAuthn por defecto. Se activa en
 *    modo «app»; el dominio declara esta app en /.well-known/assetlinks.json y el servidor acepta
 *    el origen android:apk-key-hash de su certificado de firma.
 */
class MainActivity : TauriActivity() {
  private var actualizador: ActualizadorAndroid? = null

  override fun onCreate(savedInstanceState: Bundle?) {
    enableEdgeToEdge()
    super.onCreate(savedInstanceState)

    // El contenedor raíz (android.R.id.content) existe siempre: ahí se reservan las barras del sistema
    // y el teclado, para que el WebView nunca quede debajo de ellas.
    val oscuro = (resources.configuration.uiMode and Configuration.UI_MODE_NIGHT_MASK) == Configuration.UI_MODE_NIGHT_YES
    val raiz = findViewById<View>(android.R.id.content)
    raiz.setBackgroundColor(if (oscuro) Color.parseColor("#0d1416") else Color.parseColor("#f5f7f7"))
    WindowCompat.getInsetsController(window, window.decorView).apply {
      isAppearanceLightStatusBars = !oscuro
      isAppearanceLightNavigationBars = !oscuro
    }
    ViewCompat.setOnApplyWindowInsetsListener(raiz) { v, insets ->
      val b = insets.getInsets(WindowInsetsCompat.Type.systemBars() or WindowInsetsCompat.Type.ime() or WindowInsetsCompat.Type.displayCutout())
      v.setPadding(b.left, b.top, b.right, b.bottom)
      WindowInsetsCompat.CONSUMED
    }
    ViewCompat.requestApplyInsets(raiz)
  }

  override fun onWebViewCreate(webView: WebView) {
    if (WebViewFeature.isFeatureSupported(WebViewFeature.WEB_AUTHENTICATION)) {
      WebSettingsCompat.setWebAuthenticationSupport(
        webView.settings,
        WebSettingsCompat.WEB_AUTHENTICATION_SUPPORT_FOR_APP
      )
    }

    // Actualización dentro de la app. El puente solo atiende a la pantalla
    // local (tauri.localhost); las páginas del servidor no pueden usarlo.
    actualizador = ActualizadorAndroid(this, webView)
    webView.addJavascriptInterface(actualizador!!, "CauceActualizador")

    webView.setDownloadListener { url, agente, disposicion, tipo, _ ->
      try {
        if (!url.startsWith("http")) {
          Toast.makeText(this, "Esta descarga no es compatible con la app; ábrela desde el navegador.", Toast.LENGTH_LONG).show()
          return@setDownloadListener
        }
        val nombre = URLUtil.guessFileName(url, disposicion, tipo)
        val solicitud = DownloadManager.Request(Uri.parse(url)).apply {
          setMimeType(tipo)
          CookieManager.getInstance().getCookie(url)?.let { addRequestHeader("Cookie", it) }
          addRequestHeader("User-Agent", agente)
          setTitle(nombre)
          setDescription("Cauce")
          setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
          setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, nombre)
        }
        (getSystemService(DOWNLOAD_SERVICE) as DownloadManager).enqueue(solicitud)
        Toast.makeText(this, "Descargando $nombre…", Toast.LENGTH_SHORT).show()
      } catch (e: Exception) {
        Toast.makeText(this, "No se pudo descargar: ${e.message}", Toast.LENGTH_LONG).show()
      }
    }
  }

  override fun onResume() {
    super.onResume()
    // Si la persona volvió de permitir instalar apps desde Cauce, continúa.
    actualizador?.alVolver()
  }

  override fun onDestroy() {
    actualizador?.cerrar()
    super.onDestroy()
  }
}
