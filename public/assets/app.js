(() => {
  const toggle = document.querySelector('.password-toggle');
  const password = document.getElementById('password');
  if (toggle && password) {
    toggle.hidden = false;
    toggle.addEventListener('click', () => {
      const show = password.type === 'password';
      password.type = show ? 'text' : 'password';
      toggle.textContent = show ? 'Ẩn' : 'Hiện';
      toggle.setAttribute('aria-label', show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
    });
  }

  const autoSelects = document.querySelectorAll('select[data-auto-submit="true"]');
  autoSelects.forEach((select) => {
    select.addEventListener('change', () => {
      if (select.form) {
        select.form.submit();
      }
    });
  });

  document.addEventListener('keydown', (event) => {
    if (
      event.ctrlKey ||
      event.metaKey ||
      event.altKey ||
      event.target.matches('input, select, textarea, button, a')
    ) {
      return;
    }

    if (event.key === 'ArrowLeft') {
      const prev = document.querySelector('a[data-nav="prev"]');
      if (prev && prev.href) {
        window.location.assign(prev.href);
      }
    } else if (event.key === 'ArrowRight') {
      const next = document.querySelector('a[data-nav="next"]');
      if (next && next.href) {
        window.location.assign(next.href);
      }
    }
  });
})();
