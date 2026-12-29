export function initWinterTheme(Alpine) {
    const rawEnabled = window.__WINTER_THEME__;
    const enabled =
        rawEnabled === true ||
        rawEnabled === 1 ||
        rawEnabled === '1' ||
        String(rawEnabled).toLowerCase() === 'true';

    Alpine.store('winter', {
        enabled,
        popped: 0,
        increment() {
            this.popped += 1;
        },
    });

    if (!enabled) return;

    initSnowCaps(Alpine);
    initHeroSnowCanvas(Alpine);
}

function initSnowCaps(Alpine) {
    const timers = new WeakMap();

    document.addEventListener(
        'pointerenter',
        (event) => {
            const target = event.target.closest?.('.snow-cap');
            if (!target || (!target.closest('header') && !target.closest('footer'))) return;
            if (target.dataset.snowCooldown === '1') return;

            target.dataset.snowCooldown = '1';
            target.classList.remove('is-melted');
            target.classList.add('is-shaking');

            const existing = timers.get(target);
            if (existing) clearTimeout(existing);

            setTimeout(() => {
                target.classList.remove('is-shaking');
                target.classList.add('is-melted');
            }, 430);

            const respawnDelay = 3600 + Math.floor(Math.random() * 2400);
            const timer = setTimeout(() => {
                target.classList.remove('is-melted');
                delete target.dataset.snowCooldown;
                Alpine.store('winter').increment();
            }, respawnDelay);

            timers.set(target, timer);
        },
        true
    );
}

function createSnowflakeSprite(variant = 0, size = 128) {
    const off = document.createElement('canvas');
    off.width = size;
    off.height = size;
    const ctx = off.getContext('2d');
    if (!ctx) return off;

    const cx = size / 2;
    const cy = size / 2;
    const r = size * 0.38;

    ctx.save();
    ctx.translate(cx, cy);

    // М'яке біле світіння для об'єму на темному фоні
    ctx.shadowColor = 'rgba(255, 255, 255, 0.75)';
    ctx.shadowBlur = size * 0.09;

    const grad = ctx.createRadialGradient(0, 0, r * 0.05, 0, 0, r);
    grad.addColorStop(0, '#FFFFFF');
    grad.addColorStop(0.65, '#F8F9FA');
    grad.addColorStop(1, 'rgba(255, 255, 255, 0.85)');

    ctx.strokeStyle = grad;
    ctx.fillStyle = grad;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';

    const arms = 6;
    for (let i = 0; i < arms; i++) {
        ctx.save();
        ctx.rotate((Math.PI * 2 * i) / arms);

        // Головний промінь
        ctx.lineWidth = size * 0.032;
        ctx.beginPath();
        ctx.moveTo(0, 0);
        ctx.lineTo(0, -r);
        ctx.stroke();

        // Гілки залежно від варіанту
        ctx.lineWidth = size * 0.022;
        const branches = variant === 0 ? [0.36, 0.64, 0.84] : [0.42, 0.72];

        for (const t of branches) {
            const y = -r * t;
            const len = r * (variant === 0 ? 0.24 : 0.28) * (1 - t * 0.35);

            ctx.beginPath();
            ctx.moveTo(0, y);
            ctx.lineTo(-len * 0.72, y - len * 0.72);
            ctx.moveTo(0, y);
            ctx.lineTo(len * 0.72, y - len * 0.72);
            ctx.stroke();
        }

        // Кристалічний наконечник
        if (variant === 1) {
            ctx.beginPath();
            ctx.moveTo(0, -r * 1.06);
            ctx.lineTo(-r * 0.1, -r * 0.88);
            ctx.lineTo(0, -r * 0.78);
            ctx.lineTo(r * 0.1, -r * 0.88);
            ctx.closePath();
            ctx.fill();
        }

        ctx.restore();
    }

    // Внутрішнє кільце та серцевина
    ctx.shadowBlur = size * 0.04;
    ctx.lineWidth = size * 0.018;
    ctx.beginPath();
    ctx.arc(0, 0, r * 0.24, 0, Math.PI * 2);
    ctx.stroke();

    ctx.beginPath();
    ctx.arc(0, 0, r * 0.09, 0, Math.PI * 2);
    ctx.fill();

    ctx.restore();
    return off;
}

function initHeroSnowCanvas(Alpine) {
    const canvas = document.getElementById('winter-hero-canvas');
    if (!canvas) return;

    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const sprites = [createSnowflakeSprite(0, 140), createSnowflakeSprite(1, 140)];

    let width = window.innerWidth;
    let height = window.innerHeight;
    let dpr = Math.min(window.devicePixelRatio || 1, 2);
    let rafId = null;

    // Стан вітру від мишки
    const pointer = {
        x: -9999,
        y: -9999,
        vx: 0,
        vy: 0,
        active: false,
        lastTime: 0,
    };

    const flakes = [];
    const bursts = [];
    const ripples = [];
    const FLAKE_COUNT = 28;

    const createFlake = (randomY = true) => {
        const depth = 0.55 + Math.random() * 0.45;
        const size = (28 + Math.random() * 26) * depth;

        return {
            x: Math.random() * width,
            y: randomY ? Math.random() * height : -size * 1.4,
            size,
            depth,
            vx: (Math.random() - 0.5) * 0.4,
            vy: (reducedMotion ? 0.14 : 0.55 + Math.random() * 0.85) * (0.7 + depth * 0.5),
            windVx: 0,
            windVy: 0,
            drift: Math.random() * Math.PI * 2,
            rot: Math.random() * Math.PI * 2,
            vRot: (Math.random() - 0.5) * 0.015,
            spriteIndex: Math.random() > 0.5 ? 0 : 1,
            alpha: 0.72 + depth * 0.26,
            popScale: 1,
        };
    };

    const resize = () => {
        const rect = canvas.getBoundingClientRect();
        width = Math.max(Math.round(rect.width || window.innerWidth), 1);
        height = Math.max(Math.round(rect.height || window.innerHeight), 1);
        dpr = Math.min(window.devicePixelRatio || 1, 2);

        canvas.width = Math.floor(width * dpr);
        canvas.height = Math.floor(height * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

        if (flakes.length === 0) {
            for (let i = 0; i < FLAKE_COUNT; i++) flakes.push(createFlake(true));
            flakes.sort((a, b) => a.depth - b.depth);
        }
    };

    resize();
    window.addEventListener('resize', resize, { passive: true });

    // Реакція на рух мишки як вітер
    window.addEventListener(
        'pointermove',
        (e) => {
            const now = performance.now();
            const dt = Math.max(now - (pointer.lastTime || now), 8);

            if (pointer.active) {
                const rawVx = ((e.clientX - pointer.x) / dt) * 16;
                const rawVy = ((e.clientY - pointer.y) / dt) * 16;
                pointer.vx = Math.max(-28, Math.min(28, rawVx));
                pointer.vy = Math.max(-28, Math.min(28, rawVy));
            }

            pointer.x = e.clientX;
            pointer.y = e.clientY;
            pointer.lastTime = now;
            pointer.active = true;
        },
        { passive: true }
    );

    window.addEventListener('pointerleave', () => {
        pointer.active = false;
        pointer.vx *= 0.2;
        pointer.vy *= 0.2;
    });

    // Клік по сніжинці: ударна хвиля, розліт частинок і оновлення сніжинки
    document.addEventListener('click', (e) => {
        const rect = canvas.getBoundingClientRect();
        const x = e.clientX - rect.left;
        const y = e.clientY - rect.top;

        let hitIndex = -1;
        let bestDist = Infinity;

        for (let i = flakes.length - 1; i >= 0; i--) {
            const f = flakes[i];
            const hitR = f.size * 0.72 + 16;
            const d = Math.hypot(f.x - x, f.y - y);
            if (d <= hitR && d < bestDist) {
                bestDist = d;
                hitIndex = i;
            }
        }

        if (hitIndex === -1) return;

        const hitFlake = flakes[hitIndex];
        Alpine.store('winter').increment();

        // Ударна хвиля
        ripples.push({
            x: hitFlake.x,
            y: hitFlake.y,
            r: hitFlake.size * 0.25,
            maxR: hitFlake.size * 2.4,
            life: 1,
        });

        // Розліт кристалічних іскор
        for (let i = 0; i < 18; i++) {
            const angle = (Math.PI * 2 * i) / 18 + (Math.random() - 0.5) * 0.25;
            const speed = 2 + Math.random() * 4.5;
            bursts.push({
                x: hitFlake.x,
                y: hitFlake.y,
                vx: Math.cos(angle) * speed,
                vy: Math.sin(angle) * speed,
                life: 1,
                size: 2.2 + Math.random() * 3.2,
            });
        }

        // Легкий порив вітру сусіднім сніжинкам
        for (const f of flakes) {
            const dx = f.x - hitFlake.x;
            const dy = f.y - hitFlake.y;
            const dist = Math.hypot(dx, dy) || 1;
            if (dist < 220) {
                const force = (1 - dist / 220) * 5.5;
                f.windVx += (dx / dist) * force;
                f.windVy += (dy / dist) * force;
            }
        }

        flakes[hitIndex] = createFlake(false);
        flakes.sort((a, b) => a.depth - b.depth);
    });

    const tick = () => {
        ctx.clearRect(0, 0, width, height);

        // Згасання вітру курсора між кадрами
        pointer.vx *= 0.88;
        pointer.vy *= 0.88;

        const windRadius = 210;

        for (const f of flakes) {
            f.drift += reducedMotion ? 0.002 : 0.014;

            if (pointer.active) {
                const dx = f.x - pointer.x;
                const dy = f.y - pointer.y;
                const dist = Math.hypot(dx, dy);

                if (dist < windRadius && dist > 0.001) {
                    const falloff = (1 - dist / windRadius) ** 1.5;
                    const nx = dx / dist;
                    const ny = dy / dist;

                    // Радіальне відштовхування + напрям руху мишки
                    f.windVx += (nx * 0.42 + pointer.vx * 0.045) * falloff * f.depth;
                    f.windVy += (ny * 0.32 + pointer.vy * 0.035) * falloff * f.depth;
                    f.vRot += (pointer.vx * 0.0008 + nx * 0.003) * falloff;
                }
            }

            f.windVx *= 0.94;
            f.windVy *= 0.94;
            f.vRot *= 0.985;

            f.x += f.vx + Math.sin(f.drift) * 0.45 * f.depth + f.windVx;
            f.y += f.vy + f.windVy;
            f.rot += f.vRot;

            if (f.y > height + f.size * 1.5) {
                Object.assign(f, createFlake(false));
            }
            if (f.x < -f.size * 1.5) f.x = width + f.size * 1.5;
            if (f.x > width + f.size * 1.5) f.x = -f.size * 1.5;
            if (f.y < -f.size * 2.5) f.y = -f.size * 1.5;

            const sprite = sprites[f.spriteIndex];
            ctx.save();
            ctx.globalAlpha = f.alpha;
            ctx.translate(f.x, f.y);
            ctx.rotate(f.rot);
            ctx.drawImage(sprite, -f.size / 2, -f.size / 2, f.size, f.size);
            ctx.restore();
        }

        // Ударні хвилі при кліку
        for (let i = ripples.length - 1; i >= 0; i--) {
            const rp = ripples[i];
            rp.r += (rp.maxR - rp.r) * 0.16 + 1.5;
            rp.life -= 0.045;

            if (rp.life <= 0) {
                ripples.splice(i, 1);
                continue;
            }

            ctx.save();
            ctx.globalAlpha = Math.max(0, rp.life * 0.7);
            ctx.strokeStyle = '#FFFFFF';
            ctx.lineWidth = 2;
            ctx.beginPath();
            ctx.arc(rp.x, rp.y, rp.r, 0, Math.PI * 2);
            ctx.stroke();
            ctx.restore();
        }

        // Іскри після кліку
        for (let i = bursts.length - 1; i >= 0; i--) {
            const p = bursts[i];
            p.x += p.vx;
            p.y += p.vy;
            p.vx *= 0.96;
            p.vy = p.vy * 0.96 + 0.08;
            p.life -= 0.03;

            if (p.life <= 0) {
                bursts.splice(i, 1);
                continue;
            }

            ctx.save();
            ctx.globalAlpha = Math.max(0, p.life);
            ctx.fillStyle = '#FFFFFF';
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.size, 0, Math.PI * 2);
            ctx.fill();
            ctx.restore();
        }

        rafId = requestAnimationFrame(tick);
    };

    rafId = requestAnimationFrame(tick);

    document.addEventListener('visibilitychange', () => {
        if (document.hidden && rafId) {
            cancelAnimationFrame(rafId);
            rafId = null;
        } else if (!document.hidden && !rafId) {
            rafId = requestAnimationFrame(tick);
        }
    });
}
