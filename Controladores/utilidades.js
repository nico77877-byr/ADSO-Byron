/*
 * Utilidades compartidas por todos los controladores de Vista/.
 * Se carga SIEMPRE antes del controlador de cada página:
 *   <script src="../Controladores/utilidades.js"></script>
 */

const RUTA_MODELOS = '../Modelos/';
const RUTA_LOGIN = '../Vista/login.html';
const RUTA_DASHBOARD = '../Vista/dashboard.html';

/* ---------- Sesión local (solo para pintar la interfaz) ---------- */

function guardarSesionLocal({ rol, nombre }) {
    localStorage.setItem('logeado', 'true');
    localStorage.setItem('rol', rol ?? '');
    localStorage.setItem('nombre', nombre ?? '');
}

function limpiarSesionLocal() {
    localStorage.removeItem('logeado');
    localStorage.removeItem('rol');
    localStorage.removeItem('nombre');
}

/* ---------- Comunicación con los endpoints PHP ---------- */

/**
 * Llama a un endpoint JSON y devuelve la respuesta ya validada.
 * Lanza Error (con .estado = código HTTP) si la solicitud falla.
 * Un 401 limpia la sesión local y redirige al login, salvo que
 * se indique redirigirSiNoAutorizado: false (ej. en el propio login).
 */
async function llamarApi(url, metodo = 'GET', datos = null, { redirigirSiNoAutorizado = true } = {}) {
    const opciones = { method: metodo, headers: { 'Content-Type': 'application/json' } };
    if (datos !== null) {
        opciones.body = JSON.stringify(datos);
    }

    let respuesta;
    try {
        respuesta = await fetch(url, opciones);
    } catch (error) {
        throw new Error('No hay conexión con el servidor. Verifica que Apache y MySQL estén activos.');
    }

    let resultado = null;
    try {
        resultado = await respuesta.json();
    } catch (error) {
        resultado = null;
    }

    if (respuesta.status === 401 && redirigirSiNoAutorizado) {
        limpiarSesionLocal();
        window.location.href = RUTA_LOGIN;
    }

    if (!respuesta.ok || !resultado || !resultado.success) {
        const mensaje = resultado
            ? (resultado.message || resultado.mensaje || 'No fue posible completar la solicitud.')
            : 'El servidor no devolvió una respuesta válida. Revisa el log de errores de PHP.';
        const error = new Error(mensaje);
        error.estado = respuesta.status;
        throw error;
    }

    return resultado;
}

/**
 * Valida la sesión contra el servidor (no solo contra localStorage).
 * Devuelve { rol, nombre, documento } o null si hay que abandonar la página.
 * Con soloAdmin: true, un asociado es devuelto al dashboard.
 */
async function protegerPagina({ soloAdmin = false } = {}) {
    try {
        const sesion = await llamarApi(
            `${RUTA_MODELOS}verificarSesion.php`,
            'GET',
            null,
            { redirigirSiNoAutorizado: false }
        );
        guardarSesionLocal(sesion);

        if (soloAdmin && sesion.rol !== 'admin') {
            window.location.href = RUTA_DASHBOARD;
            return null;
        }
        return sesion;
    } catch (error) {
        if (error.estado === 401) {
            limpiarSesionLocal();
            window.location.href = RUTA_LOGIN;
        } else {
            mostrarNotificacion('error', error.message);
        }
        return null;
    }
}

async function cerrarSesion() {
    try {
        await llamarApi(`${RUTA_MODELOS}cerrarSesion.php`, 'POST', {}, { redirigirSiNoAutorizado: false });
    } catch (error) {
        mostrarNotificacion('error', error.message);
        return;
    }
    limpiarSesionLocal();
    window.location.href = RUTA_LOGIN;
}

/* ---------- Notificaciones (estilos en assets/css/tema.css) ---------- */

/**
 * tipo: 'exito' | 'error' | 'info'. El mensaje se inserta como texto plano.
 */
function mostrarNotificacion(tipo, mensaje, { duracion = 4500 } = {}) {
    let contenedor = document.getElementById('contenedorNotificaciones');
    if (!contenedor) {
        contenedor = document.createElement('div');
        contenedor.id = 'contenedorNotificaciones';
        contenedor.className = 'notificaciones-club';
        document.body.append(contenedor);
    }

    const esError = tipo === 'error';
    const esInfo = tipo === 'info';

    const aviso = document.createElement('div');
    aviso.className = `notificacion-club ${esError ? 'notificacion-error' : (esInfo ? 'notificacion-info' : 'notificacion-exito')}`;
    aviso.setAttribute('role', esError ? 'alert' : 'status');

    const icono = document.createElement('span');
    icono.className = 'notificacion-icono';
    icono.setAttribute('aria-hidden', 'true');
    icono.textContent = esError ? '!' : (esInfo ? 'i' : '✓');

    const texto = document.createElement('span');
    texto.className = 'notificacion-texto';
    texto.textContent = String(mensaje ?? 'La operación terminó.');

    const cerrar = document.createElement('button');
    cerrar.type = 'button';
    cerrar.className = 'notificacion-cerrar';
    cerrar.setAttribute('aria-label', 'Cerrar notificación');
    cerrar.textContent = '×';

    const quitar = () => aviso.remove();
    cerrar.addEventListener('click', quitar);
    if (duracion > 0) {
        window.setTimeout(quitar, duracion);
    }

    aviso.append(icono, texto, cerrar);
    contenedor.append(aviso);
    return aviso;
}

/* ---------- Formato y construcción de tablas ---------- */

function formatearMoneda(valor) {
    return Number(valor || 0).toLocaleString('es-CO', {
        style: 'currency',
        currency: 'COP',
        maximumFractionDigits: 2,
    });
}

/** Crea un <td> con texto plano (nunca HTML), evitando inyección de código. */
function crearCelda(texto, clase = '') {
    const celda = document.createElement('td');
    celda.textContent = texto ?? '';
    if (clase) {
        celda.className = clase;
    }
    return celda;
}
