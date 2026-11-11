<script>
(function () {
    const $ = (id) => document.getElementById(id);

    document.querySelectorAll('[data-count-for]').forEach((el) => {
        const input = $(el.dataset.countFor);
        const max = parseInt(el.dataset.max, 10);
        const update = () => {
            el.textContent = input.value.length + '/' + max;
            el.classList.toggle('is-limit', input.value.length >= max);
        };
        input.addEventListener('input', update);
        update();
    });

    document.querySelectorAll('.toggle-password').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = $(btn.dataset.target);
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            const label = show ? 'Sembunyikan password' : 'Tampilkan password';
            btn.setAttribute('aria-label', label);
            btn.setAttribute('title', label);
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        });
    });
})();
</script>
