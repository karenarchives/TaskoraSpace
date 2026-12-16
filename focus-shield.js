(() => {
  const button = document.getElementById('focusShield');
  if (!button) return;

  const key = 'taskora-focus-shield-v1';
  const setActive = active => {
    document.body.classList.toggle('focus-shield', active);
    button.setAttribute('aria-pressed', String(active));
    button.textContent = active ? 'Keluar dari Focus Shield' : 'Aktifkan Focus Shield';
  };

  try {
    setActive(localStorage.getItem(key) === '1');
  } catch (error) {
    setActive(false);
  }

  button.addEventListener('click', () => {
    const active = !document.body.classList.contains('focus-shield');
    setActive(active);
    try {
      localStorage.setItem(key, active ? '1' : '0');
    } catch (error) {
      button.title = 'Pilihan hanya berlaku sampai halaman ditutup.';
    }
  });

  document.addEventListener('submit', event => {
    const form = event.target;
    if (form instanceof HTMLFormElement && form.dataset.confirm && !window.confirm(form.dataset.confirm))
      event.preventDefault();
  });
})();
