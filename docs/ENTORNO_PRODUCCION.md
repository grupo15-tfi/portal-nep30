# Entorno de producción: servidor de la escuela

**Sitio:** https://nepyfp30.com · **Publicado por primera vez:** 18/12/2026
**Repositorio:** https://github.com/grupo15-tfi/portal-nep30

Esta guía es para la persona que mantenga el portal. Explica cómo se publica un cambio, cómo se vuelve atrás y qué hay que cuidar en el servidor.

> **Este repositorio es público.** Acá no van claves, direcciones IP, puertos, usuarios del sistema ni datos personales. Esos datos los tiene la escuela y se entregan en persona.

**Cómo leer los comandos.** Se ejecutan en el servidor, por SSH. Lo que está entre `< >` se reemplaza:

| Texto | Qué es |
|---|---|
| `<usuario-publicación>` | El usuario del sistema con el que GitHub Actions publica. Es el dueño de los archivos del portal |

Los comandos de `php artisan` usan siempre esta forma, para no romper los permisos de los archivos:

```bash
sudo -u <usuario-publicación> sh -c 'cd /home/nepyfp30.com/portal && /opt/remi/php84/root/usr/bin/php artisan COMANDO'
```

**Nunca correr `artisan` como root.** Los archivos que crea quedan a nombre de root y el sitio puede dejar de funcionar.

---

## 1. Visión general

| Parte | Qué se usa |
|---|---|
| Sistema operativo | AlmaLinux 9 |
| Panel del servidor | Virtualmin GPL (dominio, correo, DNS, certificado y copias) |
| Servidor web | Apache con PHP-FPM |
| PHP | 8.4, instalado en `/opt/remi/php84` |
| Base de datos | MariaDB 10.11 |
| Aplicación | Laravel 13, en `/home/nepyfp30.com/portal` |
| Tareas en segundo plano | Servicio de systemd `portal-nep30-worker` |
| Envío de correos | Brevo, por SMTP |
| Copias fuera del servidor | rclone, al Google Drive de la escuela |

Node no se usa en el servidor: los estilos y scripts se compilan en GitHub.

La configuración está en `/home/nepyfp30.com/portal/.env`. Ese archivo no está en el repositorio y ninguna publicación lo toca.

---

## 2. Cómo se publica un cambio

```
rama → PR a develop → PR de develop a main → tests → aprobación manual → producción
```

1. El cambio se integra en `develop` con un PR revisado y con los tests en verde.
2. Se abre un PR de `develop` a `main` y se integra.
3. GitHub Actions (`.github/workflows/deploy.yml`) corre los tests en **MySQL 8.0** y en **MariaDB 10.11**.
4. Si pasan los de MySQL, publica en **staging**, la máquina de demostración, mientras exista.
5. Si pasan los de MySQL y los de MariaDB, el trabajo `deploy-produccion` queda **esperando aprobación**.
6. Quien tiene el permiso entra a **Actions → la ejecución → Review deployments**, marca `produccion` y aprueba.
7. GitHub compila el proyecto, lo copia al servidor y ejecuta `scripts/deploy-produccion.sh`.

La copia reemplaza el código y borra lo que ya no existe en el repositorio. No toca `.env`, `storage/` ni `public/storage`. Por eso **no hay que editar archivos en el servidor**: la publicación siguiente los pisa.

### Si staging falla o ya no existe

Staging es una máquina temporal, ajena a la escuela, y puede darse de baja. Producción **no depende de ella**: aunque `deploy-staging` termine en rojo, la publicación se puede aprobar igual.

- Mientras staging exista, conviene probar ahí antes de aprobar producción.
- Cuando se dé de baja, borrar el trabajo `deploy-staging` de `deploy.yml`. Así deja de aparecer un error en cada publicación.

### Quién aprueba

Se define en GitHub: **Settings → Environments → produccion → Required reviewers**. Para cambiar a esa persona, agregar primero a la nueva y después quitar a la anterior. Conviene que haya dos.

Si el repositorio pasa a ser privado, comprobar antes que el plan de GitHub mantenga esta aprobación. Sin ella, un cambio en `main` podría publicarse sin que nadie lo autorice.

### Antes de aprobar

- [ ] Hay una copia de seguridad de la última noche (sección 9).
- [ ] Se sabe si la versión trae migraciones: archivos nuevos en `database/migrations`.
- [ ] Es un horario de poco uso y queda tiempo para corregir si algo falla.

### Después de publicar

```bash
curl -I https://nepyfp30.com
systemctl is-active portal-nep30-worker
```

Tienen que responder `200` y `active`. Después, entrar al portal, iniciar sesión y abrir una pantalla de lo que cambió.

---

## 3. Qué hace `scripts/deploy-produccion.sh`

Se ejecuta solo en cada publicación, cuando el código ya llegó al servidor.

| Paso | Qué hace |
|---|---|
| 1 | Comprueba que exista el `.env`. Si falta, se detiene |
| 2 | Crea las carpetas de `storage` que falten |
| 3 | Pone el sitio en mantenimiento (página 503) |
| 4 | Borra la caché de configuración |
| 5 | Ejecuta las migraciones con el usuario de base de datos que puede crear estructuras |
| 6 | Crea el enlace `public/storage` y las cachés (`optimize`) |
| 7 | Ajusta permisos para que el sitio pueda escribir |
| 8 | Avisa al worker que se reinicie |
| 9 | Saca el sitio de mantenimiento |

**Si un paso falla, el script se corta y el sitio puede quedar en mantenimiento.** Primero leer el error en Actions. Si la falla está resuelta, o no afecta a la base, se vuelve a abrir con el comando `up`:

```bash
sudo -u <usuario-publicación> sh -c 'cd /home/nepyfp30.com/portal && /opt/remi/php84/root/usr/bin/php artisan up'
```

Si falló una **migración**, no abrir el sitio sin revisar: el código nuevo ya está copiado y la base puede haber quedado a medio cambiar.

---

## 4. Base de datos

Hay tres usuarios, cada uno con lo mínimo que necesita:

| Usuario | Para qué | Qué puede hacer |
|---|---|---|
| De la aplicación | El funcionamiento diario del portal | Leer y escribir datos. No puede crear, cambiar ni borrar tablas |
| De migraciones | Solo durante una publicación | Crear y cambiar tablas, triggers y vistas |
| De respaldo | Copias de la base | Solo leer |

Las claves del de la aplicación están en el `.env`. Las del de migraciones, en un archivo aparte, fuera de la carpeta del sitio, que solo lee el usuario de publicación.

La base controla varias reglas por sí misma con triggers: cupos, edad mínima, acreditación, Auditor de solo lectura y registro de auditoría. **No cambiar datos a mano en la base:** el cambio queda sin responsable en la auditoría y puede saltear los controles de la aplicación.

---

## 5. Tareas en segundo plano (worker)

Envía los correos en cola. Si se detiene, el sitio funciona pero los correos no salen.

**Ver si está activo:**

```bash
systemctl is-active portal-nep30-worker
```

**Ver si hay envíos fallidos:**

```bash
sudo -u <usuario-publicación> sh -c 'cd /home/nepyfp30.com/portal && /opt/remi/php84/root/usr/bin/php artisan queue:failed'
```

**Reiniciarlo**, por ejemplo después de cambiar el `.env`:

```bash
sudo -u <usuario-publicación> sh -c 'cd /home/nepyfp30.com/portal && /opt/remi/php84/root/usr/bin/php artisan queue:restart'
```

El worker termina lo que está haciendo, se cierra y systemd lo vuelve a levantar.

---

## 6. Cómo volver atrás una publicación

> Procedimiento previsto, todavía no usado en producción.

**Si el problema es del código:**

1. En GitHub, abrir el PR de `develop` a `main` que causó el problema y tocar **Revert**. Eso crea un PR nuevo que deshace los cambios.
2. Integrarlo en `main`. Corren los tests, como siempre.
3. Aprobar la publicación en producción.
4. Comprobar el sitio (sección 2, «Después de publicar»).

**Antes de volver a publicar esos cambios** hay que revertir también la reversión, con el botón **Revert** del PR del paso 1. Si no, Git los considera ya integrados y no los incluye.

**Límites:**

- **Las migraciones no se deshacen solas.** Revertir el código deja la base como estaba. Si la migración solo agregó tablas, columnas o triggers, muchas veces el código anterior funciona igual, pero hay que comprobarlo.
- **Si hay que deshacer la migración**, se hace antes de publicar la reversión, porque después el archivo ya no está en el servidor. Tiene que hacerlo alguien que conozca Laravel, con una copia reciente y probándolo primero en otra base.
- **Si la migración borró o transformó datos**, la única salida es restaurar la base desde una copia (sección 9). Se pierde lo cargado después de esa copia.

---

## 7. Datos iniciales

Estos seeders se ejecutaron una sola vez, al instalar:

| Seeder | Qué carga |
|---|---|
| `RolesYPermisosSeeder` | Los cuatro roles y sus permisos |
| `SeccionesSeeder` | Textos editables del sitio público |
| `CatalogoSeeder` | Los 12 planes de estudio |
| `AdministradorSeeder` | El administrador inicial |
| `SedesRealesSeeder` | Las 6 sedes reales |

**Nunca ejecutar en producción** `DatosDePruebaSeeder` ni `CompletarEstadisticasDemoSeeder`: cargan usuarios y alumnos inventados. `db:seed` los saltea porque el `.env` dice `APP_ENV=production`. Por eso **ese valor no se cambia**.

Tampoco ejecutar `migrate:fresh`, `migrate:refresh` ni `db:wipe`: borran todos los datos.

---

## 8. Correo (Brevo)

El portal envía desde `no-responder@nepyfp30.com`. Variables del `.env`:

| Variable | Valor |
|---|---|
| `MAIL_MAILER` | `smtp` |
| `MAIL_HOST` | `smtp-relay.brevo.com` |
| `MAIL_PORT` | `587` |
| `MAIL_USERNAME` | Usuario SMTP que muestra Brevo |
| `MAIL_PASSWORD` | Clave SMTP de Brevo (no es la contraseña de la cuenta) |
| `MAIL_FROM_ADDRESS` | `no-responder@nepyfp30.com` |
| `MAIL_FROM_NAME` | Nombre que ve quien recibe |

**Dominio autenticado.** Brevo firma los correos con dos registros CNAME del DNS, `brevo1._domainkey` y `brevo2._domainkey`. No borrarlos ni usar «Restablecer registros» en el DNS: los correos empezarían a rechazarse o a caer en spam. En Brevo, el dominio tiene que figurar como **Authenticated**.

**Después de cambiar algo del correo**, aplicar en este orden:

```bash
sudo -u <usuario-publicación> sh -c 'cd /home/nepyfp30.com/portal && /opt/remi/php84/root/usr/bin/php artisan config:clear'
sudo -u <usuario-publicación> sh -c 'cd /home/nepyfp30.com/portal && /opt/remi/php84/root/usr/bin/php artisan optimize'
sudo -u <usuario-publicación> sh -c 'cd /home/nepyfp30.com/portal && /opt/remi/php84/root/usr/bin/php artisan queue:restart'
```

**Enviar una prueba** (cambiar `CORREO`):

```bash
sudo -u <usuario-publicación> sh -c 'cd /home/nepyfp30.com/portal && /opt/remi/php84/root/usr/bin/php artisan tinker --execute="\Illuminate\Support\Facades\Mail::raw(\"Prueba de correo del portal\", fn(\$m) => \$m->to(\"CORREO\")->subject(\"Prueba portal NEP 30\")); echo \"enviado\";"'
```

**Si no llegan correos**, revisar en este orden: la carpeta de correo no deseado, el registro de envíos de Brevo (muestra si se entregó o rebotó), el límite diario del plan gratuito y el worker (sección 5).

Se probó el 21/12/2026. En Gmail llegó a Recibidos, con DKIM, SPF y DMARC aprobados. En Outlook, el primer envío cayó en Correo no deseado; después de marcarlo como deseado, llegó a la bandeja.

---

## 9. Copias de seguridad y restauración

| Copia | Cuándo | Dónde | Cuánto se guarda |
|---|---|---|---|
| Completa: archivos, base, correo y configuración | Todos los días, a medianoche | `/var/backups/virtualmin/AAAA-MM-DD`, en el servidor | 7 días |
| La misma, fuera del servidor | Todos los días, 1:30 | Carpeta `Respaldos-NEP30` del Google Drive de la escuela | 14 días |

La subida la hace `/etc/cron.d/respaldo-drive`. **Si falla, no avisa.** Hay que mirar la carpeta una vez por semana.

**Comprobar las copias del Drive:**

```bash
sudo rclone lsd gdrive:Respaldos-NEP30
sudo tail -n 20 /var/log/respaldo-drive.log
```

**Si se perdió el permiso de Google**, hay que autorizarlo de nuevo con la cuenta de la escuela:

```bash
sudo rclone config reconnect gdrive:
```

La conexión usa el proyecto «Respaldos NEP30» de Google Cloud. Si se borra ese proyecto, la subida deja de funcionar.

Las copias tienen datos personales y claves. **La carpeta no se comparte con nadie.**

### Restaurar

> Restaurar reemplaza los datos actuales por los de la copia. Antes, hacer una copia de cómo está todo ahora.

1. En Virtualmin: **Restaurar y backup → Restaurar Copia de Seguridad**.
2. Origen: archivo local, en la carpeta del día elegido. Si se perdió el servidor, bajar antes la carpeta desde el Drive.
3. Elegir el dominio y qué recuperar. Si el problema es solo de datos, alcanza con la base.
4. Comprobar que se puede iniciar sesión y que se ven las sedes y los cursos.

**En un servidor nuevo**, crear primero los tres usuarios de la base con los mismos nombres. Las vistas y los triggers dependen de ellos y sin esos usuarios dan error.

**Qué se probó:** el 19/12/2026 se restauró la base en una base aparte y resultó idéntica a la real. La restauración completa desde el panel **todavía no se probó de punta a punta**.

---

## 10. Mantenimiento periódico

| Tarea | Cada cuánto |
|---|---|
| Mirar que haya copias recientes en el Drive | Semanal |
| Reiniciar el servidor, en un horario sin uso | Mensual |
| Revisar el espacio libre del disco | Mensual |
| Revisar que el certificado del sitio esté vigente | Mensual |
| Probar una restauración | Cada 3 meses |
| Actualizar PHP, MariaDB y Virtualmin, con una copia reciente | Cada pocos meses |
| Actualizar las dependencias del proyecto, con un PR y los tests | Cada pocos meses |
| Cambiar las claves de los administradores | Anual, o cuando alguien se va |

Los parches de seguridad del sistema se instalan solos todos los días. El servidor **no** se reinicia solo: los del núcleo recién tienen efecto con el reinicio mensual.

El certificado vence el **02/03/2027** y está configurado para renovarse solo. **A fines de enero de 2027 hay que comprobar que se haya renovado.**

---

## 11. Secretos

**En GitHub** (Settings → Environments), cada entorno tiene los suyos:

| Secreto | Staging | Producción |
|---|---|---|
| `SSH_KEY`: llave privada para publicar | Sí | Sí |
| `SSH_HOST`: dirección del servidor | Sí | Sí |
| `SSH_USER`: usuario de publicación | Sí | Sí |
| `SSH_PORT`: puerto | No | Sí |

**En el servidor:**

| Qué | Dónde está |
|---|---|
| Clave de la aplicación, de la base y del correo | `.env` del portal |
| Clave del usuario de migraciones | Archivo aparte del usuario de publicación |
| Permiso de Google Drive | Configuración de rclone, que solo lee root |

### Cómo cambiarlos

| Secreto | Pasos |
|---|---|
| Llave de publicación | Crear un par nuevo, agregar la pública al usuario de publicación, reemplazar `SSH_KEY` en GitHub, publicar para probar y recién ahí borrar la pública anterior |
| Clave de la base (aplicación) | Cambiarla en MariaDB y en el `.env`, y aplicar los tres comandos de la sección 8. El portal da error entre un paso y el otro: hacerlo sin uso |
| Clave de la base (migraciones) | Cambiarla en MariaDB y en su archivo. Se comprueba en la publicación siguiente |
| Clave SMTP | Crear una nueva en Brevo, cambiarla en el `.env`, aplicar los tres comandos, enviar una prueba y borrar la anterior |
| Permiso de Google | Volver a autorizar con el comando de la sección 9 |

**`APP_KEY` no se cambia** sin entender el efecto: cierra todas las sesiones y vuelve ilegible lo que la aplicación haya cifrado.

### Cuando alguien deja el proyecto

- [ ] Quitar su usuario del servidor y del panel.
- [ ] Quitarlo del repositorio y de los que aprueban publicaciones, después de poner a otra persona.
- [ ] Cambiar la llave de publicación y las claves de la base.
- [ ] Quitarlo del proyecto de Google Cloud y de Brevo.
