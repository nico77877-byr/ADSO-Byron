let esAdminGlobal = false;
const modalPago = new bootstrap.Modal(document.getElementById("modalPago"));
const modalDetalles = new bootstrap.Modal(document.getElementById("modalDetallesPrestamo"));
let listaGlobalPagos = [];

document.addEventListener("DOMContentLoaded", () => {
    cargarDatosGenerales();
    const hoy = new Date().toISOString().split('T')[0];
    const inputFechaPago = document.getElementById('fechaPago');
    if (inputFechaPago) inputFechaPago.value = hoy;
});

async function cargarDatosGenerales() {
    await cargarPrestamosAsociado();
    await cargarHistorialPagos();
}

async function cargarHistorialPagos() {
    const tablaPagos = document.getElementById("tablaPagos");
    const seccionHistorial = document.getElementById("seccionHistorialAsociado");

    try {
        const respuesta = await fetch("../Modelos/gestionarPagos.php");
        const resultado = await respuesta.json();
        
        if (resultado.success) {
            listaGlobalPagos = resultado.pagos;
        }

        if (esAdminGlobal) {
            if (seccionHistorial) seccionHistorial.style.display = "none";
            return;
        } else {
            if (seccionHistorial) seccionHistorial.style.display = "block";
        }

        tablaPagos.replaceChildren();

        if (!resultado.success || resultado.pagos.length === 0) {
            tablaPagos.innerHTML = `<tr><td colspan="3" class="text-center text-muted py-4">No tienes pagos registrados.</td></tr>`;
            return;
        }

        resultado.pagos.forEach(pago => {
            const fila = document.createElement("tr");
            const valorFormateado = Number(pago.valorCuota).toLocaleString("es-CO", { 
                style: "currency", 
                currency: "COP" 
            });

            [pago.numeroCuota, valorFormateado, pago.fechaPago].forEach((valor) => {
                const celda = document.createElement("td");
                celda.textContent = valor;
                fila.append(celda);
            });
            tablaPagos.append(fila);
        });

    } catch (error) {
        console.error("Error historial:", error);
    }
}

async function cargarPrestamosAsociado() {
    const tablaPrestamos = document.getElementById("tablaMisPrestamos");
    const encabezado = document.getElementById("encabezadoTablaPrestamos");
    const subtitulo = document.getElementById("subtituloPrestamos");

    try {
        const respuesta = await fetch("../Modelos/gestionarPrestamos.php");
        const resultado = await respuesta.json();

        if (!resultado.success) {
            throw new Error(resultado.message || "Error al cargar los préstamos.");
        }

        esAdminGlobal = (resultado.rol === "admin");

        if (esAdminGlobal) {
            subtitulo.textContent = "Gestión de Préstamos y Pagos de Asociados";
            encabezado.innerHTML = `
                <th>Asociado</th>
                <th>Valor Préstamo</th>
                <th>Tasa</th>
                <th>Cuotas</th>
                <th>Pagos registrados</th>
                <th>Fecha</th>
                <th>Estado</th>
                <th class="text-center">Acciones / Detalles</th>
            `;
        } else {
            subtitulo.textContent = "Mis Préstamos Activos y Aprobados";
            encabezado.innerHTML = `
                <th>Valor Préstamo</th>
                <th>Tasa Interés</th>
                <th>Cuotas</th>
                <th>Pagos registrados</th>
                <th>Fecha</th>
                <th>Estado</th>
                <th>Acciones</th>
            `;
        }

        tablaPrestamos.replaceChildren();

        if (resultado.prestamos.length === 0) {
            const colSpan = esAdminGlobal ? 8 : 7;
            tablaPrestamos.innerHTML = `<tr><td colspan="${colSpan}" class="text-center py-4 text-muted">No hay préstamos registrados.</td></tr>`;
            return;
        }

        resultado.prestamos.forEach(prestamo => {
            const fila = document.createElement("tr");
            const valorFormateado = Number(prestamo.valorPrestamo).toLocaleString("es-CO", { 
                style: "currency", 
                currency: "COP" 
            });

            const estadoActual = prestamo.estadoActual || prestamo.estado;
            let badgeEstado = '<span class="badge bg-secondary">Pendiente</span>';
            if (estadoActual === 'Aprobado') {
                badgeEstado = '<span class="badge bg-success">Aprobado</span>';
            } else if (estadoActual === 'Rechazado') {
                badgeEstado = '<span class="badge bg-dark">Rechazado</span>';
            } else if (estadoActual === 'Pagado') {
                badgeEstado = '<span class="badge bg-dark">Pagado</span>';
            }

            if (esAdminGlobal) {
                [
                    `${prestamo.nombres} ${prestamo.apellidos}`,
                    valorFormateado,
                    `${prestamo.tasaInteres}%`,
                    prestamo.numeroCuotas,
                    `${prestamo.cuotasPagadas}/${prestamo.numeroCuotas}`,
                    prestamo.fechaPrestamo,
                ].forEach((valor) => {
                    const celda = document.createElement("td");
                    celda.textContent = valor;
                    fila.append(celda);
                });
                const celdaEstado = document.createElement("td");
                celdaEstado.innerHTML = badgeEstado;
                fila.append(celdaEstado);
                const acciones = document.createElement("td");
                acciones.className = "text-center";
                const botonDetalles = document.createElement("button");
                botonDetalles.type = "button";
                botonDetalles.className = "btn btn-sm btn-outline-dark";
                botonDetalles.textContent = "Ver detalles";
                botonDetalles.addEventListener("click", () => verDetallesPrestamo(prestamo));
                acciones.append(botonDetalles);
                fila.append(acciones);
            } else {
                let botonAccion = '<span class="text-muted small">Esperando aprobación</span>';
                const datos = [
                    valorFormateado,
                    `${prestamo.tasaInteres}%`,
                    prestamo.numeroCuotas,
                    `${prestamo.cuotasPagadas}/${prestamo.numeroCuotas}`,
                    prestamo.fechaPrestamo,
                ];
                datos.forEach((valor) => {
                    const celda = document.createElement("td");
                    celda.textContent = valor;
                    fila.append(celda);
                });
                const celdaEstado = document.createElement("td");
                celdaEstado.innerHTML = badgeEstado;
                fila.append(celdaEstado);
                const celdaAccion = document.createElement("td");
                if (estadoActual === 'Aprobado') {
                    const botonPagar = document.createElement("button");
                    botonPagar.type = "button";
                    botonPagar.className = "btn btn-sm btn-dark";
                    botonPagar.textContent = "Pagar cuota";
                    botonPagar.addEventListener("click", () => abrirModalPago(prestamo.idPrestamo));
                    celdaAccion.append(botonPagar);
                } else if (estadoActual === 'Pagado') {
                    celdaAccion.textContent = "Cuotas completas";
                } else {
                    celdaAccion.innerHTML = botonAccion;
                }
                fila.append(celdaAccion);
            }

            tablaPrestamos.append(fila);
        });

    } catch (error) {
        console.error("Error:", error);
        tablaPrestamos.innerHTML = `<tr><td colspan="${esAdminGlobal ? 8 : 7}" class="text-center py-4 text-danger">Error al cargar la información.</td></tr>`;
    }
}

function verDetallesPrestamo(prestamo) {
    document.getElementById("detAsociado").textContent = `${prestamo.nombres} ${prestamo.apellidos} (Doc: ${prestamo.documento || 'N/A'})`;
    document.getElementById("detValor").textContent = Number(prestamo.valorPrestamo).toLocaleString("es-CO", { style: "currency", currency: "COP" });
    document.getElementById("detTasa").textContent = `${prestamo.tasaInteres}%`;
    document.getElementById("detCuotas").textContent = prestamo.numeroCuotas;
    document.getElementById("detEstado").textContent = prestamo.estadoActual || prestamo.estado;

    const abonosDelPrestamo = listaGlobalPagos.filter(p => p.idPrestamo == prestamo.idPrestamo);
    const tablaAbonos = document.getElementById("tablaAbonosDetalle");
    const lblTotalPagado = document.getElementById("detTotalPagado");

    tablaAbonos.replaceChildren();
    let sumaAcumulada = 0;

    if (abonosDelPrestamo.length === 0) {
        tablaAbonos.innerHTML = `<tr><td colspan="3" class="text-center text-muted">Este préstamo aún no registra abonos.</td></tr>`;
    } else {
        abonosDelPrestamo.forEach(abono => {
            sumaAcumulada += Number(abono.valorCuota);
            const filaAbono = document.createElement("tr");
            const valorAbonoFormateado = Number(abono.valorCuota).toLocaleString("es-CO", { style: "currency", currency: "COP" });
            [abono.numeroCuota, valorAbonoFormateado, abono.fechaPago].forEach((valor) => {
                const celda = document.createElement("td");
                celda.textContent = valor;
                filaAbono.append(celda);
            });
            tablaAbonos.append(filaAbono);
        });
    }

    lblTotalPagado.textContent = sumaAcumulada.toLocaleString("es-CO", { style: "currency", currency: "COP" });
    modalDetalles.show();
}

function abrirModalPago(idPrestamo) {
    document.getElementById("idPrestamoSeleccionado").value = idPrestamo;
    document.getElementById("valorPago").value = "";
    modalPago.show();
}

document.getElementById("formRegistrarPago").addEventListener("submit", async (e) => {
    e.preventDefault();
    
    const datosPago = {
        idPrestamo: document.getElementById("idPrestamoSeleccionado").value,
        valorCuota: Number(document.getElementById("valorPago").value),
        fechaPago: document.getElementById("fechaPago").value
    };

    try {
        const respuesta = await fetch("../Modelos/gestionarPagos.php", {
            method: "POST",
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(datosPago)
        });

        const resultado = await respuesta.json();
        if (!respuesta.ok || !resultado.success) {
            throw new Error(resultado.message || "No se pudo registrar el pago.");
        }

        alert(resultado.message);
        modalPago.hide();
        cargarDatosGenerales();
    } catch (error) {
        alert("Aviso: " + error.message);
    }
});