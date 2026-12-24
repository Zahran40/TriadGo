// Animated tracking map: sails a ship along its sea route and stops at the last port it has reached.
// <div class="ship-map" data-voyages='[...]'> comes from resources/views/components/ship-map.blade.php
(function () {
    'use strict';

    const SVG = 'http://www.w3.org/2000/svg';
    const landUrl = document.currentScript.dataset.land;
    const calm = matchMedia('(prefers-reduced-motion: reduce)');
    let land;

    // Mercator, with latitude and longitude in the same unit
    const y = (lat) => -Math.log(Math.tan(Math.PI / 4 + (lat * Math.PI) / 360)) * (180 / Math.PI);
    const el = (name, attributes = {}, parent = null) => {
        const node = document.createElementNS(SVG, name);
        for (const key in attributes) node.setAttribute(key, attributes[key]);
        parent?.append(node);
        return node;
    };
    const loadLand = () => land ??= fetch(landUrl).then((r) => r.json()).then((shapes) => shapes.map((shape) => {
        let d = '';
        for (let i = 0; i < shape.length; i += 2) d += `${i ? 'L' : 'M'}${shape[i] / 10} ${y(shape[i + 1] / 10).toFixed(2)}`;
        return d + 'Z';
    }).join(''));

    class ShipMap {
        constructor(root) {
            this.root = root;
            this.voyages = JSON.parse(root.dataset.voyages);
            this.index = 0;
            this.svg = el('svg', { role: 'img', 'aria-hidden': 'true' });
            root.querySelector('.ship-map-sea').append(this.svg);
            const id = `land-${Math.random().toString(36).slice(2)}`;
            this.land = el('path', { id, class: 'land' }, this.svg);
            [-360, 360].forEach((x) => el('use', { href: `#${id}`, x, class: 'land' }, this.svg));
            this.layer = el('g', {}, this.svg);
            this.caption = root.querySelector('[data-caption]');
            this.title = root.querySelector('[data-title]');
            root.querySelector('[data-replay]')?.addEventListener('click', () => this.play());
            loadLand().then((d) => this.land.setAttribute('d', d)).catch(() => {});
            this.draw();
            new ResizeObserver(() => { this.fit(); this.place(this.done); }).observe(this.svg);
            // Start when the map is on screen, so nobody misses the voyage
            new IntersectionObserver(([entry]) => {
                this.visible = entry.isIntersecting;
                if (this.visible && !this.started) { this.started = true; this.play(); }
            }, { threshold: .3 }).observe(root);
        }

        get voyage() { return this.voyages[this.index]; }

        draw() {
            const { path, ports } = this.voyage;
            this.points = path.map(([lon, lat]) => [lon, y(lat)]);
            this.length = [0];
            this.points.forEach((p, i) => { if (i) this.length[i] = this.length[i - 1] + Math.hypot(p[0] - this.points[i - 1][0], p[1] - this.points[i - 1][1]); });
            this.done = 0;
            this.layer.replaceChildren();
            const d = 'M' + this.points.map((p) => p.join(' ')).join('L');
            el('path', { d, class: 'lane' }, this.layer);
            this.sailed = el('polyline', { class: 'sailed' }, this.layer);
            this.dots = ports.map((port) => el('circle', { cx: this.points[port.point][0], cy: this.points[port.point][1], class: 'port' }, this.layer));
            this.labels = ports.map((port) => {
                const label = el('text', { class: 'port-label' }, this.layer);
                label.textContent = port.name.replace(/ \(.*/, '');
                return label;
            });
            this.ship = el('g', { class: 'ship' }, this.layer);
            this.hull = el('g', {}, this.ship);
            el('circle', { r: 17 }, this.hull);
            el('path', { d: 'M-11 2 L11 -1 L7.5 7.5 Q0 10 -8.5 7.5 Z M-6.5 0 L-6.5 -5 L0 -6 L0 -1 Z M-5 -6.3 L-5 -10 L-2 -10.4 L-2 -6.8 Z' }, this.hull);
            if (this.title) this.title.textContent = this.voyage.title;
            this.fit();
            this.place(0);
        }

        // Zoom to the route, whatever the size of the screen
        fit() {
            const { clientWidth: w, clientHeight: h } = this.svg;
            if (!w || !h) return;
            const xs = this.points.map((p) => p[0]);
            const ys = this.points.map((p) => p[1]);
            const [x0, x1, y0, y1] = [Math.min(...xs), Math.max(...xs), Math.min(...ys), Math.max(...ys)];
            const padX = Math.min(70, w * .16);
            const padY = Math.min(48, h * .16);
            this.unit = Math.max((x1 - x0) / (w - 2 * padX), (y1 - y0) / (h - 2 * padY), 14 / w);
            const [vw, vh] = [w * this.unit, h * this.unit];
            this.box = [(x0 + x1 - vw) / 2, (y0 + y1 - vh) / 2, vw, vh];
            this.svg.setAttribute('viewBox', this.box.join(' '));
            this.svg.style.setProperty('--u', this.unit);
            this.dots.forEach((dot) => dot.setAttribute('r', 4.5 * this.unit));
            this.labels.forEach((label, i) => {
                const [px, py] = this.points[this.voyage.ports[i].point];
                const right = px > this.box[0] + vw * .72;
                const top = i % 2 === 0 ? 1 : -1;
                label.setAttribute('font-size', 12 * this.unit);
                label.setAttribute('text-anchor', right ? 'end' : 'start');
                label.setAttribute('x', px + (right ? -20 : 20) * this.unit);
                label.setAttribute('y', py + (top > 0 ? 16 : -10) * this.unit);
            });
        }

        // Put the ship at a distance along the route
        place(distance) {
            if (!this.unit) return;
            this.done = distance;
            let i = this.length.findIndex((l) => l >= distance);
            if (i < 1) i = distance > 0 ? this.points.length - 1 : 1;
            const [a, b] = [this.points[i - 1], this.points[i]];
            const part = Math.min(1, (distance - this.length[i - 1]) / (this.length[i] - this.length[i - 1] || 1));
            const at = [a[0] + (b[0] - a[0]) * part, a[1] + (b[1] - a[1]) * part];
            if (Math.abs(b[0] - a[0]) > .05) this.flip = b[0] < a[0] ? -1 : 1;
            this.sailed.setAttribute('points', [...this.points.slice(0, i), at].map((p) => p.join(',')).join(' '));
            this.ship.setAttribute('transform', `translate(${at}) scale(${this.unit})`);
            this.hull.setAttribute('transform', `scale(${this.flip ?? 1} 1)`);
            let last = 0;
            this.voyage.ports.forEach((port, n) => {
                const reached = this.length[port.point] <= distance + 1e-6;
                if (reached) last = n;
                this.dots[n].classList.toggle('reached', reached);
            });
            // First and last port, unless the name of the current port needs the room (small screens)
            const [lx, ly] = this.points[this.voyage.ports[last].point];
            this.labels.forEach((label, n) => {
                const [px, py] = this.points[this.voyage.ports[n].point];
                const free = Math.abs(px - lx) > 95 * this.unit || Math.abs(py - ly) > 44 * this.unit;
                label.classList.toggle('shown', n === last || ((n === 0 || n === this.labels.length - 1) && free));
            });
        }

        say(text) { if (this.caption) this.caption.textContent = text; }

        async play() {
            const run = this.run = Symbol('run');
            const { ports, current, status, example } = this.voyage;
            const wait = (ms) => new Promise((done) => setTimeout(done, ms));
            const name = (n) => `${ports[n].name}, ${ports[n].country}`;
            const target = this.length[ports[current].point];

            if (calm.matches) {
                this.place(target);
                return this.say(status);
            }

            const pace = 6500 / (this.length[ports[current].point] || 1);
            this.place(0);
            this.say(current ? `Departing from ${name(0)}` : status);
            await wait(900);
            for (let n = 1; n <= current && run === this.run; n++) {
                const [from, to] = [this.length[ports[n - 1].point], this.length[ports[n].point]];
                this.say(`Sailing to ${name(n)}`);
                await this.sail(from, to, Math.max(700, (to - from) * pace), run);
                if (run !== this.run) return;
                if (n < current) { this.say(`Arrived at ${name(n)}`); await wait(750); }
            }
            if (run !== this.run) return;
            this.say(status);
            if (!example && this.voyages.length < 2) return;

            await wait(3200);
            while ((!this.visible || document.hidden) && run === this.run) await wait(500);
            if (run !== this.run) return;
            this.index = (this.index + 1) % this.voyages.length;
            this.draw();
            this.play();
        }

        sail(from, to, duration, run) {
            return new Promise((done) => {
                let start;
                const frame = (now) => {
                    if (run !== this.run) return done();
                    const t = Math.min(1, (now - (start ??= now)) / duration);
                    this.place(from + (to - from) * (t < .5 ? 2 * t * t : 1 - (2 - 2 * t) ** 2 / 2));
                    t < 1 ? requestAnimationFrame(frame) : done();
                };
                requestAnimationFrame(frame);
            });
        }
    }

    document.querySelectorAll('.ship-map').forEach((root) => new ShipMap(root));
})();
