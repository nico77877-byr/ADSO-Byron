const listaactividades = document.getElementById("listaActividades");
let esAdministrador = false;
let actividades = [];
let accionesConfiguradas = false;
const formularioActividad = document.getElementById("formActividad");
const modalActividad = new bootstrap.Modal(document.getElementById("modalActividad"));

document.addEventListener("DOMContentLoaded", () => {
    const hoy = new Date().toISOString().split('T')[0];
    
    const inputFechaEvento = document.getElementById("fechaEvento");
    if (inputFechaEvento) inputFechaEvento.min = hoy;

    const inputFechaLimite = document.getElementById("fechaLimite");
    if (inputFechaLimite) inputFechaLimite.min = hoy;

    cargarActividades();
});

async function solicitarApi(metodo, datos) {
    const opciones = {
        method: metodo,
        headers: { 'Content-Type': 'application/json' },
    }

    if (datos) {
        opciones.body = JSON.stringify(datos);
    }
    const respuesta = await fetch("../Modelos/gestionarActividades.php", opciones);
    const resultado = await respuesta.json();
    if (respuesta.status === 401) {
        window.location.href = "../Vista/login.html";
    }
    if (!respuesta.ok) {
        throw new Error(resultado.message || resultado.mensaje || "Error en la solicitud");
    }
    return resultado;
}

async function cargarActividades() {
    try {
        const resultado = await solicitarApi("GET");
        esAdministrador = resultado.rol === "admin";
        configurarAcciones();
        actividades = resultado.actividades;
        mostrarActividades();

    } catch (error) {
        alert("Error al cargar las actividades: " + error.message);
    }

    function mostrarActividades() {
        listaactividades.replaceChildren();
        if (actividades.length === 0) {
            const fila = document.createElement("tr");
            const celda = document.createElement("td");
            celda.colSpan = 7;
            celda.className = "text-center py-4 text-muted";
            celda.textContent = "No hay actividades disponibles.";
            fila.append(celda);
            listaactividades.append(fila);
            return;
        }

        const hoy = new Date().toISOString().split('T')[0];

        actividades.forEach((actividad) => {
            const fila = document.createElement("tr");
            
            const recaudadoFormateado = actividad.totalRecaudado === null 
                ? "Pendiente" 
                : Number(actividad.totalRecaudado).toLocaleString("es-CO", { style: "currency", currency: "COP" });
            const moneda = (valor) => Number(valor || 0).toLocaleString("es-CO", {
                style: "currency",
                currency: "COP",
            });
            const cantidadParticipantes = Number(actividad.participantes || 0);
            const celdaDistribucion = document.createElement("td");
            const detalleDistribucion = document.createElement("small");
            detalleDistribucion.className = "d-block";
            detalleDistribucion.textContent =
                `Fondo: ${moneda(actividad.montoFondo)} · Asociados: ${moneda(actividad.montoAsociados)}`;
            const detalleParticipantes = document.createElement("small");
            detalleParticipantes.className = "text-secondary";
            detalleParticipantes.textContent = cantidadParticipantes > 0
                ? `${cantidadParticipantes} participante(s); ${moneda(actividad.valorPorAsociado)} por asociado`
                : "Sin participantes inscritos";
            const estadoReparto = document.createElement("span");
            estadoReparto.className = Number(actividad.repartoRegistrado) === 1
                ? "badge text-bg-dark mt-1"
                : "badge text-bg-secondary mt-1";
            estadoReparto.textContent = Number(actividad.repartoRegistrado) === 1
                ? "Reparto registrado"
                : "Pendiente de cierre";
            celdaDistribucion.append(detalleDistribucion, detalleParticipantes, estadoReparto);

            fila.append(
                crearCelda(actividad.nombreActividad),
                crearCelda(actividad.fechaEvento),
                crearCelda(actividad.municipio),
                crearCelda(actividad.fechaLimite ?? "No definida"),
                crearCelda(recaudadoFormateado),
                celdaDistribucion
            );

            const tdAccion = document.createElement("td");
            tdAccion.className = "text-center text-nowrap";

            if (esAdministrador) {
                const botonEditar = document.createElement("button");
                botonEditar.type = "button";
                botonEditar.className = "btn btn-sm btn-outline-primary me-1";
                botonEditar.innerHTML = '<i class="bi bi-pencil-square"></i>';
                botonEditar.title = "Editar";
                botonEditar.addEventListener("click", () => abrirEdicion(actividad));

                if (Number(actividad.repartoRegistrado) !== 1 && actividad.fechaEvento <= hoy) {
                    const botonDistribuir = document.createElement("button");
                    botonDistribuir.type = "button";
                    botonDistribuir.className = "btn btn-sm btn-dark me-1";
                    botonDistribuir.textContent = "Cerrar y distribuir";
                    botonDistribuir.addEventListener("click", () => cerrarActividad(actividad));
                    tdAccion.append(botonDistribuir);
                }

                const botonEliminar = document.createElement("button");
                botonEliminar.type = "button";
                botonEliminar.className = "btn btn-sm btn-outline-dark";
                botonEliminar.innerHTML = '<i class="bi bi-trash"></i>';
                botonEliminar.title = "Eliminar";
                botonEliminar.addEventListener("click", () => eliminarActividad(actividad));

                tdAccion.append(botonEditar, botonEliminar);
            } else {
                const fechaLimite = actividad.fechaLimite;
                if ((!fechaLimite || hoy <= fechaLimite) && hoy <= actividad.fechaEvento) {
                    const botonInscribirse = document.createElement("button");
                    botonInscribirse.type = "button";
                    botonInscribirse.className = "btn btn-sm btn-success";
                    botonInscribirse.innerHTML = '<i class="bi bi-check-circle me-1"></i> Inscribirme';
                    botonInscribirse.addEventListener("click", () => inscribirAActividad(actividad.idActividad));
                    tdAccion.append(botonInscribirse);
                } else {
                    const spanCerrado = document.createElement("span");
                    spanCerrado.className = "badge bg-secondary";
                    spanCerrado.textContent = "Inscripción cerrada";
                    tdAccion.append(spanCerrado);
                }
            }

            fila.append(tdAccion);
            listaactividades.append(fila);
        });
    }

    function crearCelda(texto) {
        const celda = document.createElement("td");
        celda.textContent = texto;
        return celda;
    }
}

async function inscribirAActividad(idActividad) {
    if (!confirm("¿Deseas confirmar tu participación en esta actividad?")) return;

    try {
        const respuesta = await solicitarApi("POST", { accion: "inscribir", idActividad: idActividad });
        alert(respuesta.message || "Te has inscrito correctamente.");
        cargarActividades();
    } catch (error) {
        alert("Error al inscribirse: " + error.message);
    }
}

async function eliminarActividad(actividad) {
    const confirmar = window.confirm(`¿Desea eliminar la actividad "${actividad.nombreActividad}"?`);
    if (!confirmar) return;

    try {
        await solicitarApi("DELETE", { idActividad: actividad.idActividad });
        await cargarActividades();
        alert("Se eliminó correctamente");
    } catch (error) {
        alert(error.message);
    }
}

async function cerrarActividad(actividad) {
    const confirmado = window.confirm(
        `¿Cerrar "${actividad.nombreActividad}" y registrar el reparto del recaudo? Esta acción no se puede deshacer.`
    );
    if (!confirmado) return;

    try {
        const resultado = await solicitarApi("POST", {
            accion: "cerrar",
            idActividad: Number(actividad.idActividad),
        });
        await cargarActividades();
        alert(
            `${resultado.message}\nFondo del club: ${moneda(resultado.reparto.montoFondo)}\n` +
            `Asociados: ${moneda(resultado.reparto.montoAsociados)}`
        );
    } catch (error) {
        alert(error.message);
    }
}

function moneda(valor) {
    return Number(valor || 0).toLocaleString("es-CO", {
        style: "currency",
        currency: "COP",
    });
}

function configurarAcciones() {
    if (accionesConfiguradas) return;
    const botonNueva = document.getElementById("nuevaActividad");
    const encabezadoAcciones = document.getElementById("encabezadoAcciones");

    if (esAdministrador) {
        if(botonNueva) botonNueva.classList.remove("d-none");
        if(encabezadoAcciones) encabezadoAcciones.classList.remove("d-none");
        accionesConfiguradas = true;
    }
}

function abrirEdicion(actividad) {
    formularioActividad.reset();
    document.getElementById("idActividad").value = actividad.idActividad;
    document.getElementById("nombreActividad").value = actividad.nombreActividad;
    document.getElementById("fechaEvento").value = actividad.fechaEvento;
    document.getElementById("municipio").value = actividad.municipio;
    document.getElementById("fechaLimite").value = actividad.fechaLimite ?? "";
    document.getElementById("totalRecaudado").value = actividad.totalRecaudado ?? "";

    document.getElementById("campoTotalRecaudado").classList.remove("d-none");
    document.getElementById("tituloModalActividad").textContent = "Editar Actividad";
    document.getElementById("guardarActividad").textContent = "Guardar Cambios";
    modalActividad.show();
}

document.getElementById("nuevaActividad")?.addEventListener("click", () => {
    formularioActividad.reset();
    document.getElementById("idActividad").value = "";
    document.getElementById("campoTotalRecaudado").classList.add("d-none");
    document.getElementById("tituloModalActividad").textContent = "Nueva Actividad";
    document.getElementById("guardarActividad").textContent = "Guardar Actividad";
});

formularioActividad.addEventListener("submit", async (evento) => {
    evento.preventDefault();
    const idActividad = document.getElementById("idActividad").value;

    const fechaEvento = document.getElementById("fechaEvento").value;
    const fechaLimite = document.getElementById("fechaLimite").value;
    const hoy = new Date().toISOString().split('T')[0];

    if (fechaLimite < hoy) {
        alert("La fecha límite de inscripción no puede ser anterior a hoy.");
        return;
    }

    const datos = {
        nombreActividad: document.getElementById("nombreActividad").value.trim(),
        fechaEvento: fechaEvento,
        fechaLimite: fechaLimite,
        municipio: document.getElementById("municipio").value.trim(),
    }
    
    if (idActividad) {
        datos.idActividad = Number(idActividad);
        const total = document.getElementById("totalRecaudado")?.value;
        datos.totalRecaudado = (total === "" || total === undefined) ? null : Number(total); 
    }

    try {
        await solicitarApi(idActividad ? "PUT" : "POST", datos); 
        modalActividad.hide();
        alert("Guardado correctamente");
        cargarActividades();
    } catch (error) { 
        alert(error.message);
    }
});