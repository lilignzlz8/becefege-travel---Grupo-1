# Becefegé Travel

Sitio web de una agencia de viajes ficticia de Guayaquil, Ecuador. Catálogo de paquetes turísticos, carrito, compra en línea con pago simulado, comprobante imprimible y panel de administración con roles.

> **Proyecto académico.** La empresa, los datos, los clientes y los pagos son ficticios. No se procesan cobros reales y no se guarda el número completo de ninguna tarjeta ni su CVV.

## Integrantes · Grupo 1

- Barahona Montero Stalyn Rodolfo
- Chalen Parraga Jonathan David
- Fajardo Moran Cristhian Joel
- Gallardo Suarez Tania Paola
- Gonzalez Parrales Lucciola Angela

El nombre de la agencia viene de las iniciales de nuestros apellidos, **B**arahona, **C**halen, **F**ajardo, **G**allardo y **G**onzález (**BCFGG**), pronunciadas en español: «Becefegé».

## Tecnologías

- PHP 8 sin frameworks, con PDO y consultas preparadas
- MySQL / MariaDB (XAMPP)
- HTML, CSS y JavaScript sin librerías, más [Three.js r128](https://cdnjs.com/libraries/three.js/r128) para el globo 3D de la portada
- Tipografías Inter Tight e Instrument Serif (Google Fonts)
- Fotografías libres de [Unsplash](https://unsplash.com), descargadas y comprimidas en `assets/img/`

## Funciones

**Clientes**

- Registro e inicio de sesión. El catálogo se ve sin cuenta; para pagar hay que ingresar.
- Portada con globo terráqueo 3D y rutas de vuelo desde Guayaquil, cifras animadas y aparición progresiva al hacer scroll.
- Catálogo por categorías con buscador y filtros de precio, duración y orden.
- Detalle de cada paquete: galería con visor, itinerario día por día, qué incluye y qué no, paquetes relacionados y botón "Consultar por WhatsApp" con mensaje prellenado.
- Carrito (agregar, quitar, cambiar cantidades) con animación del producto volando al carrito.
- Compra en pasos: resumen, datos del pasajero, método de pago y confirmación.
- Pago simulado con tarjeta (formato automático, detección Visa/Mastercard, tarjeta 3D que gira al escribir el CVV, animación de "procesando pago"), transferencia o depósito.
- Comprobante con vista previa y botón "Imprimir o guardar como PDF" (estilos de impresión limpios): logo, razón social, RUC, dirección, número, fecha, cliente, detalle, subtotal, IVA 15% y total.
- **Mi cuenta**: perfil con sus datos (cédula, celular, nacimiento, ciudad, dirección), botón para actualizarlos y cambio de contraseña (pide la contraseña actual; cambiar el correo también la pide). Muestra compras, viajeros, total invertido y el próximo viaje.
- "Mis compras" con historial, acceso a cada comprobante y estado de las solicitudes de cancelación.
- **Solicitar cancelación** de un viaje con motivo y política de reembolso visible: 15 días o más antes del viaje, 100 %; de 7 a 14 días, 50 %; menos de 7 días, sin reembolso. La compra no se anula sola: la revisa el personal.
- Formulario de contacto que guarda los mensajes en la base de datos.
- Botón flotante de WhatsApp en todas las páginas.

**Panel de administración** (`/admin`)

- Resumen: ventas totales, número de compras, paquetes vendidos hoy, clientes nuevos, pendientes por atender, quién está de turno ahora, marcaje propio de entrada y salida, ventas por categoría y por mes.
- **Ventas del día**: cuántos paquetes se vendieron, qué se compró y quién lo compró, cuántos usuarios se registraron, resumen por paquete, comparativo de los últimos 14 días y exportación a CSV (Excel). Se puede elegir cualquier día.
- Clientes registrados con filtro por rango de fechas y **ficha de cada cliente** con todos sus datos (excepto la contraseña), historial de compras, solicitudes y mensajes.
- Compras con detalle, cambio de estado (anular exige motivo), notas internas e **historial de movimientos** de cada compra.
- **Anulaciones y confirmaciones**: solicitudes de cancelación (aprobar y anular con el reembolso calculado, o rechazar con respuesta al cliente), pagos por transferencia o depósito por confirmar o anular, y registro de solicitudes recibidas por WhatsApp, teléfono, correo u oficina.
- CRUD de paquetes con foto principal y galería (JPG, PNG o WebP de máximo 2 MB, renombradas y guardadas en `uploads/`), ocultar, destacar en portada y eliminar.
- CRUD de categorías y de tipos de servicio: la base está lista para vender hoteles, transporte o seguros sin tocar código.
- Recursos Humanos: empleados por **área** y cargo; crear, editar, cambiar rol, desactivar y restablecer clave; filtros por área, rol y estado.
- **Áreas**: crear áreas nuevas (por ejemplo Marketing u Operaciones) y agregarles empleados.
- **Turnos y horarios**: tipos de turno (mañana, tarde, jornada completa o los que se creen) y horario semanal de cada persona.
- **Asistencia**: quién está de turno ahora, registro diario (presente, atraso automático tras 10 minutos de tolerancia, falta, permiso, vacaciones, día libre) con entrada y salida, botón para marcar presentes a los programados y reporte mensual por empleado.
- **Mi perfil** del personal: sus datos, cambio de contraseña, su horario, su resumen de asistencia y marcaje de entrada y salida.
- Bandeja de mensajes de contacto.
- Confirmaciones dentro de la página (sin `alert` ni `confirm`).

**Permisos por rol**

| Sección | Administrador | Vendedor | Soporte |
|---|:-:|:-:|:-:|
| Resumen, compras, clientes y Mi perfil | ✓ | ✓ | ✓ (solo consulta) |
| Ventas del día | ✓ | ✓ | |
| Registrar solicitudes de cancelación | ✓ | ✓ | ✓ |
| Aprobar cancelaciones, confirmar pagos y anular compras | ✓ | ✓ | |
| Paquetes y categorías | ✓ | ✓ | |
| Tipos de servicio, empleados, áreas, turnos y asistencia | ✓ | | |
| Mensajes de contacto | ✓ | | ✓ |

## Seguridad

- Contraseñas con `password_hash` / `password_verify`.
- Todas las consultas con PDO y sentencias preparadas.
- Token CSRF en todos los formularios POST.
- Sesión con cookie `HttpOnly` y `SameSite=Lax`, modo estricto y `session_regenerate_id` al iniciar sesión.
- Salida escapada con `htmlspecialchars`.
- Validación en cliente y en servidor.
- Control de acceso por rol en cada página del panel.
- Freno a intentos repetidos de inicio de sesión.
- Subida de imágenes validada por tipo real (fileinfo) y tamaño; `uploads/` no ejecuta PHP.
- `.htaccess` bloquea el acceso directo a `includes/`, `sql/` y `config.php`.
- La ficha de cliente nunca consulta el hash de la contraseña. Cambiar contraseña o correo exige la contraseña actual.
- Cada anulación, confirmación de pago y nota queda registrada con fecha y responsable en el historial de la compra.

## Estructura

```
becefege/
├── admin/                 Panel de administración (una página por sección)
├── assets/
│   ├── css/               style.css (sitio) y admin.css (panel)
│   ├── js/                main.js, globe.js (Three.js), pago.js, admin.js
│   └── img/               paquetes/ (fotos de cada destino) y site/
├── includes/              app.php (conexión, sesión, utilidades), rrhh.php (turnos y asistencia), header, footer y componentes
├── referencia-diseno/     vista-previa.html, diseño aprobado
├── sql/becefege.sql       Esquema y datos de ejemplo
├── uploads/               Fotos subidas desde el panel (no se versionan)
├── config.example.php     Plantilla de configuración
├── index.php, catalogo.php, paquete.php, carrito.php, checkout.php,
├── comprobante.php, mis-compras.php, perfil.php, cancelar.php,
└── login.php, registro.php, logout.php, contacto.php, 404.php
```

## Instalación en XAMPP

1. Copia la carpeta `becefege` dentro de `C:\xampp\htdocs\`.
2. Inicia **Apache** y **MySQL** desde el panel de XAMPP.
3. Importa la base de datos. Desde phpMyAdmin (pestaña *Importar*, archivo `sql/becefege.sql`) o por consola:
   ```
   C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\becefege\sql\becefege.sql
   ```
4. Copia `config.example.php` como `config.php` y ajusta los datos (puerto de MySQL, número de WhatsApp, correo).
5. Abre <http://localhost/becefege/>.

## Credenciales de prueba

| Rol | Usuario | Clave |
|---|---|---|
| Administrador | admin@becefege.test | Admin123* |
| Vendedor | vendedor@becefege.test | Vendedor123 |
| Soporte | soporte@becefege.test | Soporte123 |
| Cliente | cliente@becefege.test | Cliente123 |

Otros empleados de ejemplo: `gabriel.ortiz@becefege.test` y `monica.salas@becefege.test` (Vendedor123), `kevin.rojas@becefege.test` (Soporte123). Los demás clientes de ejemplo también usan `Cliente123`.

Las últimas compras, registros, solicitudes y la asistencia de ejemplo se crean relativas a la fecha en que importas el SQL, para que "Ventas del día", "De turno ahora" y "Anulaciones" muestren actividad. Si quieres volver a ese estado, importa otra vez `sql/becefege.sql`. Para pagar con tarjeta usa números ficticios como `4111 1111 1111 1111` (Visa) o `5555 5555 5555 4444` (Mastercard), cualquier vencimiento futuro y cualquier CVV.

## Créditos

Fotografías de Unsplash, de uso libre según la [licencia de Unsplash](https://unsplash.com/license). Proyecto universitario sin fines comerciales.
