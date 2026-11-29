# Despliegue de Cauce en Kubernetes

## URLs y recursos

- URL: **https://cause.iguzman.com.mx**
- Namespace: `cause`
- Release Helm: `cause`
- Imagen: `gmr27/cause:<tag>` y `gmr27/cause:latest`
- MySQL: `cause-mysql.cause.svc.cluster.local:3306`, base `cause`
- Almacenamiento persistente:
  - `cause-mysql-data` (2 Gi)
  - `cause-storage` (2 Gi): fotos, estados de cuenta, logs, caché y sesiones

## Archivos

| Archivo | Función |
|---|---|
| `Dockerfile` | PHP 8.3 + Apache, extensiones y cliente MySQL |
| `.dockerignore` | Evita copiar `.env`, secretos, `storage`, `node_modules` y Helm |
| `docker/init-db.sh` | Inicializa la base la primera vez y aplica migraciones después |
| `sql/cluster-seed-rates.sql` | Tasas iniciales USD/EUR solo para una base nueva |
| `sql/migrations/20261114_savings_bags_investment.sql` | Bolsas de ahorro, transferencias y portafolio |
| `sql/migrations/20261114_wishlist_goals_covers.sql` | Abonos a deseos y portadas de tarjetas |
| `sql/migrations/20261128_tarjetas_plastico.sql` | Color del plástico de tarjetas de crédito |
| `bin/quotes.php` | Actualiza cotizaciones de BMV/EUA y cripto |
| `helm/cause/templates/cronjob-quotes.yaml` | CronJob diario de cotizaciones |
| `helm/cause/` | Chart con app, MySQL, PVCs, Secret e Ingress/TLS |
| `deploy.sh` | Build, push, Helm upgrade y verificación |

## Primer despliegue y actualizaciones

```bash
cd /home/edgar/Documentos/programacion/Cauce

# Tag autoincremental
./deploy.sh

# O un tag explícito
./deploy.sh 4
```

El script:

1. Verifica Docker, Helm, kubectl, npm y Docker Hub.
2. Genera `helm/cause/values.local.yaml` con contraseñas aleatorias si no existe.
3. Compila CSS/JS con `npm run build`. `public/assets/{css,js}` no se versionan
   y la imagen no ejecuta gulp, así que en un clon nuevo hay que correr `npm ci` antes.
4. Construye y publica `gmr27/cause:<tag>` y `:latest`.
5. Ejecuta `helm upgrade --install` en el namespace `cause`.
6. Espera MySQL, la app y el certificado TLS.

> **Importante:** conserva `helm/cause/values.local.yaml`. Contiene las contraseñas
> de MySQL. Si lo borras después de inicializar la base, la app no podrá conectarse.

## Base de datos

La primera vez que arranca el pod, `init-db.sh` detecta que `users` no existe e
importa:

- `sql/schema.sql` adaptado a la base `cause`.
- `sql/seed.sql`: 5 métodos, 23 categorías, documentos legales y 6 lecciones.
- `sql/cluster-seed-rates.sql`: tasas iniciales MXN/USD/EUR.

La base queda **sin usuarios**. Después, cada despliegue solo aplica migraciones
nuevas registradas en `schema_migrations`; no vuelve a ejecutar el seed para no
sobrescribir documentos legales o lecciones editadas desde administración.

### Migración de bolsas e inversiones

La migración `20261114_savings_bags_investment.sql` agrega:

- `cuentas_ahorro` y `transferencias_ahorro`;
- `cuenta_id` en metas, aportaciones y retiros;
- `es_saldo_inicial` y `es_reasignacion` en aportaciones/retiros;
- `inversiones_posiciones` e `inversiones_precios`;
- `neto_aportado_centavos` en `patrimonio_snapshots`.

Para usuarios con ahorros existentes crea automáticamente la bolsa
**“Ahorro general”** y asigna ahí sus metas y movimientos. No se pierde
historial.

### Tipos de inversión personalizados

La migración `20261114_custom_investment_instruments.sql` crea
`instrumentos_inversion` y cambia `instrumento` de ENUM a `VARCHAR(40)` en
aportaciones, retiros y fondos. Los tipos propios se guardan como `u<id>`.
Es idempotente y no modifica datos existentes.

### Borrado en cascada de transferencias

`20261114_transfers_fk_cascade.sql` cambia las claves de bolsa de
`transferencias_ahorro` de `RESTRICT` a `CASCADE`. Sin ella, eliminar a un
usuario que hizo transferencias o movió metas falla con el error 1451.
No es idempotente; `init-db.sh` la aplica una sola vez.

### Abonos a deseos y portadas

`20261114_wishlist_goals_covers.sql` agrega `lista_deseos.meta_id` (la meta
de ahorro que se crea con el primer «Abonar» de un deseo), el tipo de meta
`deseo` y `portada_path` en deseos, bolsas, metas, deudas y posiciones. Las
portadas (200 × 200 px, JPEG) se guardan en `storage/uploads/portadas/<user_id>/`
dentro del PVC `cause-storage`. No es idempotente; `init-db.sh` la aplica una
sola vez.

### Compartir, acreditar en un paso y suscripciones (2026-11-15)
Migraciones nuevas, todas no idempotentes (`init-db.sh` las aplica una sola vez,
solo estructura, sin tocar datos existentes):

- `20261114_compartir.sql`: tipo de categoría `compartir` (el frasco Compartir
  de Cinco frascos deja de sumarse a Donación) y tabla `compartidos`.
- `20261115_acreditar_temas.sql`: `gastos_recurrentes.no_controlado_hasta`
  (recurrentes enviados a «no controlado» al acreditar) y
  `users.tema_textura_opacidad`.
- `20261115_gasto_vinculos.sql`: `gastos.deuda_exceso_id` y
  `deuda_exceso_centavos` para deshacer el exceso mandado a deuda al borrar
  un gasto.
- `20261115_suscripciones_avisos.sql`: `notificaciones.descartada` (cerrar
  con X) y campos de seguimiento de suscripciones en `gastos_recurrentes`.

### Tipo de categoría «Mejora» (2026-11-22)

`20261122_tipo_mejora.sql` agrega el valor `mejora` al ENUM
`metodo_categorias.tipo`. Es un tipo de gasto planificado (aprendizaje,
formación o desarrollo personal) que se comporta como `controlada` para
gastos, subcategorías, disponible y cumplimiento, pero se etiqueta aparte.
La migración solo cambia el ENUM: no reclasifica ninguna categoría existente.
Cada persona puede cambiar el tipo de una categoría en un método propio desde
Ajustes → Ingreso → Método → Editar.

### Tarjetas de crédito y reparto personalizable (2026-11-27)

Dos migraciones nuevas, no idempotentes (`init-db.sh` las aplica una sola vez,
solo estructura y catálogos; no borra ni reinicia datos):

- `20261127_tarjetas_credito.sql`: agrega los datos opcionales de tarjeta a
  `deudas` (`banco`, `marca`, `ultimos4`, `titular`, `limite_credito_centavos`,
  `gat`, `dia_corte`, `dia_pago`, `notas`, `archivada_at`), el vínculo
  `gastos.tarjeta_id` con sus montos aplicados y `gastos_recurrentes.tarjeta_id`.
  El saldo de la tarjeta sigue siendo `deudas.saldo_actual_centavos`, así que
  Patrimonio y Deudas lo incluyen sin cambios.
- `20261127_reparto_categorias.sql`: agrega categorías opcionales con
  porcentaje `NULL` a los métodos del catálogo (Educación, Salud, Desarrollo
  personal). No cambian el reparto de nadie hasta que la persona les asigne un
  porcentaje desde el editor.

### Actualización dentro de la app Android (1.0.3)

A partir de 1.0.3 la app descarga el APK, verifica SHA-256, paquete,
`versionCode` y firma, y abre el instalador de Android desde su pantalla local.
Android siempre muestra su confirmación de instalación; no se puede omitir sin
device-owner/MDM o Play Store. La primera actualización desde 1.0.2 todavía usa
el flujo viejo (navegador y notificación), porque ese APK no contiene el puente
nativo. Las siguientes ya se hacen dentro de la app.

### Cotizaciones automáticas

El CronJob `cause-quotes` ejecuta `php /var/www/html/bin/quotes.php` con el
horario `15 22 * * 1-5` UTC. Se puede desactivar o cambiar en `values.yaml`:

```yaml
quotes:
  enabled: true
  schedule: "15 22 * * 1-5"
  concurrencyPolicy: Forbid
```

- BMV/EUA: Yahoo Finance, sin API key.
- Cripto: CoinGecko.
- CETES/fondos: valor manual desde la interfaz.
- Si un proveedor falla, se conserva el último precio y se marca desactualizado.
- El botón **Actualizar cotizaciones** de `/inversion` fuerza la actualización
  para el usuario actual.

### Crear el primer administrador

Registra una cuenta desde la web y luego promuévela:

```bash
kubectl exec -n cause deploy/cause-mysql -- \
  sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" cause \
  -e "UPDATE users SET rol=\"admin\" WHERE email=\"TU_CORREO\";"'
```

## Verificación rápida

```bash
kubectl get pods,svc,ingress,pvc -n cause
kubectl get certificate -n cause
kubectl get cronjob -n cause
kubectl create job --from=cronjob/cause-quotes cause-quotes-manual -n cause
curl -sS https://cause.iguzman.com.mx/api/app/version
helm list -n cause
```

## Notas

- TLS automático con `cert-manager` y `ClusterIssuer letsencrypt-prod`.
- Ingress clase `public`, igual que el resto del clúster.
- El contenedor no incluye `.env`; toda la configuración llega por variables de
  entorno del Deployment.
- Web Push queda desactivado (`PUSH_ENABLED=false`). Para activarlo se deben
  añadir las claves VAPID al Secret y al Deployment.
- No hay backups automáticos de MySQL; el PVC `cause-mysql-data` conserva los
  datos entre actualizaciones.
