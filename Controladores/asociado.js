const formregistro = document.getElementById('formRegistroAsociado');

formregistro.addEventListener('submit', async function (e) {
    e.preventDefault();
    const botonGuardar = formregistro.querySelector('button[type="submit"]');
    const mensaje = document.getElementById("mensajeRegistro");
    const asociado = Object.fromEntries(new FormData(formregistro).entries());

    if (asociado.clave !== asociado.confirmarClave) {
        mensaje.textContent = "Las contraseñas no coinciden.";
        return;
    }

    if (
        asociado.clave.length < 8
        || !/[A-Z]/.test(asociado.clave)
        || !/[a-z]/.test(asociado.clave)
        || !/\d/.test(asociado.clave)
        || !/[@$!%*?&_\-#]/.test(asociado.clave)
    ) {
        mensaje.textContent = "La contraseña debe tener 8 caracteres e incluir mayúscula, minúscula, número y símbolo.";
        return;
    }

    delete asociado.confirmarClave;

    botonGuardar.disabled = true;
    mensaje.textContent = 'Guardando...';
    mensaje.dataset.tipo = '';

    try {
        const respuesta = await fetch(formregistro.action, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'}, 
            body: JSON.stringify(asociado)
        });
        
        const resultado = await respuesta.json();
        mensaje.textContent = resultado.mensaje || 'No fue posible guardar los datos.';

        if (respuesta.ok && resultado.success) {
            formregistro.reset();
            mensaje.dataset.tipo = 'exito';
        } else {
            mensaje.dataset.tipo = 'error';
        }
    } catch (error) {
        console.error('Error:', error);
        mensaje.textContent = 'Error al guardar los datos.';
        mensaje.dataset.tipo = 'error';
    } finally {
        botonGuardar.disabled = false;
    }
});