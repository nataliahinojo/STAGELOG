// Validación en el navegador. Es una ayuda para el usuario:
// el servidor vuelve a comprobarlo todo.
document.querySelectorAll('form[data-validar]').forEach((formulario) => {
  formulario.noValidate = true; // usamos nuestros propios mensajes

  const campos = () => formulario.querySelectorAll('input:not([type="hidden"]), select, textarea');

  function mensajeDe(campo) {
    const valor = campo.value.trim();
    const validez = campo.validity;

    if (campo.required && valor === '') return 'Este campo es obligatorio.';
    if (validez.badInput) return 'El valor no es válido.';
    if (validez.typeMismatch) return 'Escribe un correo válido.';
    if (campo.minLength > 0 && campo.value.length < campo.minLength) {
      return `Escribe al menos ${campo.minLength} caracteres.`;
    }
    if (campo.dataset.igualQue && campo.value !== formulario.elements[campo.dataset.igualQue].value) {
      return 'Las contraseñas no coinciden.';
    }
    if (campo.hasAttribute('data-uid') && valor !== '') {
      const uid = valor.replace(/[\s:-]/g, '');
      if (!/^([0-9a-f]{8}|[0-9a-f]{14}|[0-9a-f]{20})$/i.test(uid)) {
        return 'El UID debe tener 8, 14 o 20 caracteres hexadecimales (0-9, A-F).';
      }
    }
    if (campo.hasAttribute('data-no-futuro') && new Date(valor).getTime() > Date.now() + 5 * 60000) {
      return 'La hora del suceso no puede estar en el futuro.';
    }
    return '';
  }

  function revisar(campo) {
    const mensaje = mensajeDe(campo);
    const hueco = document.getElementById(`error-${campo.name}`);
    if (hueco) hueco.textContent = mensaje;
    if (mensaje) campo.setAttribute('aria-invalid', 'true');
    else campo.removeAttribute('aria-invalid');
    return mensaje === '';
  }

  formulario.addEventListener('submit', (evento) => {
    const incorrectos = [...campos()].filter((campo) => !revisar(campo));
    if (incorrectos.length) {
      evento.preventDefault();
      incorrectos[0].focus();
    }
  });

  // Cuando un campo marcado se corrige, el error desaparece.
  formulario.addEventListener('input', (evento) => {
    if (evento.target.getAttribute('aria-invalid') === 'true') revisar(evento.target);
  });
});
