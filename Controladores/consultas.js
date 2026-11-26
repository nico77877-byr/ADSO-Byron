const configuracionConsultas = {
    asociados: { campos: [] },
    mujeres: { campos: [] },
    cantidad_prestamos: { campos: [] },
    prestamos: { campos: [] },
    prestamos_rango: {
        campos: [
            { nombre: "fechaInicio", etiqueta: "Fecha inicial", tipo: "date" },
            { nombre: "fechaFin", etiqueta: "Fecha final", tipo: "date" },
        ],
    },
    sogamoso: { campos: [] },
    prestamos_asociado: {
        campos: [{ nombre: "documento", etiqueta: "Número de documento", tipo: "text" }],
    },
    total_pagado: {
        campos: [{ nombre: "documento", etiqueta: "Número de documento", tipo: "text" }],
    },
    actividades_2018: { campos: [] },
    actividades_recaudo: { campos: [] },
    actividades_asociado: {
        campos: [{ nombre: "documento", etiqueta: "Número de documento", tipo: "text" }],
    },
    pagos_prestamo: {
        campos: [{ nombre: "idPrestamo", etiqueta: "Código del préstamo", tipo: "number" }],
    },
    paipa: { campos: [] },
    participantes_actividad: {
        campos: [{ nombre: "nombreActividad", etiqueta: "Nombre de la actividad", tipo: "text" }],
    },
};

const formularioConsulta = document.getElementById("formConsulta");
const selectorConsulta = document.getElementById("tipoConsulta");
const filtrosConsulta = document.getElementById("filtrosConsulta");
const mensajeConsulta = document.getElementById("mensajeConsulta");
const resultadoConsulta = document.getElementById("resultadoConsulta");
const botonConsulta = document.getElementById("ejecutarConsulta");
const botonImprimir = document.getElementById("imprimirConsulta");

selectorConsulta.addEventListener("change", () => {
    actualizarFiltros();
    resultadoConsulta.classList.add("d-none");
    botonImprimir.classList.add("d-none");
    mensajeConsulta.className = "alert d-none";
});
botonImprimir.addEventListener("click", () => window.print());

function actualizarFiltros() {
    filtrosConsulta.replaceChildren();
    const configuracion = configuracionConsultas[selectorConsulta.value];

    if (!configuracion) {
        return;
    }

    configuracion.campos.forEach((campo) => {
        const columna = document.createElement("div");
        columna.className = "col-md-6 col-lg-4";
        const etiqueta = document.createElement("label");
        etiqueta.className = "form-label";
        etiqueta.htmlFor = `filtro-${campo.nombre}`;
        etiqueta.textContent = campo.etiqueta;

        const entrada = document.createElement("input");
        entrada.className = "form-control";
        entrada.id = etiqueta.htmlFor;
        entrada.name = campo.nombre;
        entrada.type = campo.tipo;
        entrada.required = true;
        if (campo.tipo === "number") {
            entrada.min = "1";
            entrada.step = "1";
        }
        if (campo.nombre === "documento") {
            entrada.inputMode = "numeric";
            entrada.maxLength = 20;
            entrada.pattern = "[0-9]{1,20}";
        }
        columna.append(etiqueta, entrada);
        filtrosConsulta.append(columna);
    });
}

function mostrarMensaje(texto, tipo) {
    mensajeConsulta.className = `alert alert-${tipo}`;
    mensajeConsulta.textContent = texto;
}

function formatearValor(valor, tipo) {
    if (valor === null || valor === undefined || valor === "") {
        return "—";
    }
    if (tipo === "money") {
        return new Intl.NumberFormat("es-CO", {
            style: "currency",
            currency: "COP",
            maximumFractionDigits: 2,
        }).format(Number(valor));
    }
    return String(valor);
}

function mostrarFilas(columnas, filas) {
    const encabezado = document.getElementById("encabezadoResultado");
    const cuerpo = document.getElementById("filasResultado");
    encabezado.replaceChildren();
    cuerpo.replaceChildren();

    columnas.forEach((columna) => {
        const celda = document.createElement("th");
        celda.scope = "col";
        celda.textContent = columna.label;
        encabezado.append(celda);
    });

    if (filas.length === 0) {
        const fila = document.createElement("tr");
        const celda = document.createElement("td");
        celda.colSpan = columnas.length;
        celda.className = "text-center text-secondary py-4";
        celda.textContent = "La consulta no encontró registros.";
        fila.append(celda);
        cuerpo.append(fila);
        return;
    }

    filas.forEach((registro) => {
        const fila = document.createElement("tr");
        columnas.forEach((columna) => {
            const celda = document.createElement("td");
            celda.textContent = formatearValor(registro[columna.key], columna.type);
            fila.append(celda);
        });
        cuerpo.append(fila);
    });
}

formularioConsulta.addEventListener("submit", async (evento) => {
    evento.preventDefault();
    if (!formularioConsulta.reportValidity()) {
        return;
    }

    const parametros = new URLSearchParams({ reporte: selectorConsulta.value });
    new FormData(formularioConsulta).forEach((valor, nombre) => {
        if (nombre !== "tipoConsulta") {
            parametros.set(nombre, String(valor).trim());
        }
    });

    botonConsulta.disabled = true;
    resultadoConsulta.classList.add("d-none");
    mensajeConsulta.className = "alert alert-secondary";
    mensajeConsulta.textContent = "Consultando...";

    try {
        const respuesta = await fetch(`../Modelos/consultas.php?${parametros.toString()}`);
        const resultado = await respuesta.json();
        if (respuesta.status === 401) {
            window.location.href = "login.html";
            return;
        }
        if (!respuesta.ok || !resultado.success) {
            throw new Error(resultado.message || "No fue posible ejecutar la consulta.");
        }

        document.getElementById("tituloResultado").textContent = resultado.titulo;
        document.getElementById("cantidadResultados").textContent = `${resultado.filas.length} registro(s)`;
        mostrarFilas(resultado.columnas, resultado.filas);
        resultadoConsulta.classList.remove("d-none");
        botonImprimir.classList.remove("d-none");
        mensajeConsulta.className = "alert d-none";
    } catch (error) {
        botonImprimir.classList.add("d-none");
        mostrarMensaje(error.message, "danger");
    } finally {
        botonConsulta.disabled = false;
    }
});
