const DEFAULTS = {
    color: '79, 70, 229',   // RGB indigo
    count: 80,
    mobileCount: 35,
    speed: 0.5,
    minSize: 1,
    maxSize: 3.5,
    opacity: 0.45,
    linkDistance: 150,
    linkOpacity: 0.3,
    mouseDistance: 160,
};

function initParticles(container) {
    const opts = {
        ...DEFAULTS,
        ...(container.dataset.color && { color: container.dataset.color }),
        ...(container.dataset.count && { count: +container.dataset.count }),
        ...(container.dataset.speed && { speed: +container.dataset.speed }),
    };

    const canvas = document.createElement('canvas');
    canvas.setAttribute('aria-hidden', 'true');
    container.appendChild(canvas);
    const ctx = canvas.getContext('2d');

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const mouse = { x: null, y: null };
    let width = 0, height = 0, particles = [], rafId = null, visible = true;

    const targetCount = () => (window.innerWidth < 768 ? opts.mobileCount : opts.count);

    const createParticle = (x, y) => {
        const angle = Math.random() * Math.PI * 2;
        const velocity = opts.speed * (0.4 + Math.random() * 0.8);
        return {
            x: x ?? Math.random() * width,
            y: y ?? Math.random() * height,
            vx: Math.cos(angle) * velocity,
            vy: Math.sin(angle) * velocity,
            r: opts.minSize + Math.random() * (opts.maxSize - opts.minSize),
        };
    };

    const resize = () => {
        const dpr = window.devicePixelRatio || 1;
        width = container.clientWidth;
        height = container.clientHeight;
        canvas.width = width * dpr;
        canvas.height = height * dpr;
        canvas.style.width = width + 'px';
        canvas.style.height = height + 'px';
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

        const target = targetCount();
        while (particles.length < target) particles.push(createParticle());
        if (particles.length > target) particles.length = target;
    };

    const draw = () => {
        ctx.clearRect(0, 0, width, height);

        for (const p of particles) {
            if (!reduceMotion) {
                p.x += p.vx;
                p.y += p.vy;
                // keluar layar -> muncul dari sisi seberang
                if (p.x < -10) p.x = width + 10;
                if (p.x > width + 10) p.x = -10;
                if (p.y < -10) p.y = height + 10;
                if (p.y > height + 10) p.y = -10;
            }
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
            ctx.fillStyle = `rgba(${opts.color}, ${opts.opacity})`;
            ctx.fill();
        }

        // garis antar titik
        for (let i = 0; i < particles.length; i++) {
            for (let j = i + 1; j < particles.length; j++) {
                const a = particles[i], b = particles[j];
                const d = Math.hypot(a.x - b.x, a.y - b.y);
                if (d < opts.linkDistance) {
                    ctx.beginPath();
                    ctx.moveTo(a.x, a.y);
                    ctx.lineTo(b.x, b.y);
                    ctx.strokeStyle = `rgba(${opts.color}, ${(1 - d / opts.linkDistance) * opts.linkOpacity})`;
                    ctx.lineWidth = 1;
                    ctx.stroke();
                }
            }
            // garis ke kursor
            if (mouse.x !== null) {
                const p = particles[i];
                const d = Math.hypot(p.x - mouse.x, p.y - mouse.y);
                if (d < opts.mouseDistance) {
                    ctx.beginPath();
                    ctx.moveTo(p.x, p.y);
                    ctx.lineTo(mouse.x, mouse.y);
                    ctx.strokeStyle = `rgba(${opts.color}, ${(1 - d / opts.mouseDistance) * 0.6})`;
                    ctx.lineWidth = 1;
                    ctx.stroke();
                }
            }
        }
    };

    const loop = () => {
        draw();
        if (visible && !reduceMotion) rafId = requestAnimationFrame(loop);
    };

    // posisi kursor relatif terhadap container (dibaca dari window,
    // jadi tetap jalan walau konten hero menutupi canvas)
    const toLocal = (e) => {
        const rect = container.getBoundingClientRect();
        const x = e.clientX - rect.left;
        const y = e.clientY - rect.top;
        return x >= 0 && y >= 0 && x <= rect.width && y <= rect.height ? { x, y } : null;
    };

    window.addEventListener('mousemove', (e) => {
        const pos = toLocal(e);
        mouse.x = pos ? pos.x : null;
        mouse.y = pos ? pos.y : null;
    });
    document.addEventListener('mouseleave', () => { mouse.x = mouse.y = null; });

    window.addEventListener('click', (e) => {
        const pos = toLocal(e);
        if (!pos || particles.length > targetCount() * 2) return;
        for (let i = 0; i < 3; i++) particles.push(createParticle(pos.x, pos.y));
    });

    // hemat baterai: berhenti saat hero tidak terlihat
    new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        if (visible && !rafId) { rafId = requestAnimationFrame(loop); }
        if (!visible && rafId) { cancelAnimationFrame(rafId); rafId = null; }
    }).observe(container);

    new ResizeObserver(resize).observe(container);

    resize();
    loop();
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-particles]').forEach(initParticles);
});