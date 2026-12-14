const formLogin = document.getElementById('formLogin');
const mensajeLogin = document.getElementById('mensajeLogin');

formLogin.addEventListener('reset', () => {
    mensajeLogin.textContent = '';
});

formLogin.addEventListener('submit', async (evento) => {
    evento.preventDefault();

    const boton = formLogin.querySelector('button[type="submit"]');
    const datos = Object.fromEntries(new FormData(formLogin).entries());
    datos.email = String(datos.email ?? '').trim();

    mensajeLogin.textContent = '';
    boton.disabled = true;

    try {
        const resultado = await llamarApi(
            formLogin.getAttribute('action'),
            'POST',
            datos,
            { redirigirSiNoAutorizado: false }
        );

        guardarSesionLocal(resultado);
        window.location.href = `${RUTA_DASHBOARD}?v=${Date.now()}`;
    } catch (error) {
        mensajeLogin.textContent = error.message;
        boton.disabled = false;
    }
});
