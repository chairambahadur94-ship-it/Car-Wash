/**
 * SmartFactory MES - SCADA Interactions & Offline SVG Chart Renderers (Vanilla JS)
 */

document.addEventListener('DOMContentLoaded', () => {
    const escapeHtml = (str) => String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    // 1. Mobile Sidebar Drawer Toggle
    const sidebar        = document.getElementById('sidebar');
    const sidebarToggle  = document.getElementById('sidebarToggle');
    const sidebarClose   = document.getElementById('sidebarClose');
    const sidebarOverlay = document.getElementById('sidebarOverlay');

    function closeSidebar() {
        if (sidebar) sidebar.classList.remove('open');
        if (sidebarOverlay) sidebarOverlay.classList.remove('open');
    }

    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', () => {
            sidebar.classList.add('open');
            if (sidebarOverlay) sidebarOverlay.classList.add('open');
        });
    }
    if (sidebarClose) sidebarClose.addEventListener('click', closeSidebar);
    if (sidebarOverlay) sidebarOverlay.addEventListener('click', closeSidebar);

    // 2. Live Plant Clock in Topbar
    const liveClock = document.getElementById('liveClock');
    if (liveClock) {
        const updateClock = () => {
            const now = new Date();
            liveClock.textContent = now.toLocaleString(undefined, {
                month: 'short',
                day: '2-digit',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false,
            });
        };
        updateClock();
        setInterval(updateClock, 1000);
    }

    // 3. Dark / Light Theme Toggle (Persisted in localStorage)
    const themeBtn = document.getElementById('themeToggle');
    function syncThemeLabel() {
        if (!themeBtn) return;
        const isLight = document.documentElement.dataset.theme === 'light';
        const lbl = themeBtn.querySelector('.theme-label');
        if (lbl) lbl.textContent = isLight ? 'Dark' : 'Light';
        // Sync SVG donut, trend, and report chart colors on theme change
        document.querySelectorAll('[data-donut-chart] text[font-size="28"]').forEach((el) => {
            el.setAttribute('fill', isLight ? '#0D1F38' : '#F1F5FC');
        });
        document.querySelectorAll('[data-donut-chart] circle[stroke^="rgba"]').forEach((el) => {
            el.setAttribute('stroke', isLight ? 'rgba(15,35,66,0.1)' : 'rgba(6,20,38,0.85)');
        });
        document.querySelectorAll('[data-trend-chart] line, [data-report-chart] line').forEach((el) => {
            el.setAttribute('stroke', isLight ? 'rgba(15,35,66,0.12)' : 'rgba(148,184,224,0.12)');
        });
        document.querySelectorAll('[data-trend-chart] text, [data-report-chart] text').forEach((el) => {
            el.setAttribute('fill', isLight ? '#475E7A' : '#9AAEC4');
        });
    }
    if (themeBtn) {
        themeBtn.addEventListener('click', () => {
            const next = document.documentElement.dataset.theme === 'light' ? 'dark' : 'light';
            document.documentElement.dataset.theme = next;
            try { localStorage.setItem('sf_theme', next); } catch {}
            syncThemeLabel();
        });
    }

    // 3b. Subtle 3D Perspective Tilt on KPI Cards (Desktop Pointer Only)
    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!prefersReduced && window.matchMedia && window.matchMedia('(pointer: fine)').matches) {
        document.querySelectorAll('.kpi-card').forEach((card) => {
            card.addEventListener('mousemove', (e) => {
                const r = card.getBoundingClientRect();
                const rx = ((e.clientY - r.top) / r.height - 0.5) * -6;
                const ry = ((e.clientX - r.left) / r.width - 0.5) * 6;
                card.style.transform = `perspective(700px) rotateX(${rx.toFixed(2)}deg) rotateY(${ry.toFixed(2)}deg) translateY(-4px)`;
            });
            card.addEventListener('mouseleave', () => {
                card.style.transform = '';
            });
        });
    }

    // 3c. Password Visibility Toggle
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.togglePassword);
            if (!input) return;
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            btn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });
    });

    // 4. Dismissible Alert Banners
    document.querySelectorAll('.alert-close').forEach((btn) => {
        btn.addEventListener('click', () => {
            const alert = btn.closest('.alert');
            if (alert) alert.remove();
        });
    });

    document.querySelectorAll('.alert-dismissible.alert-success, .alert-dismissible.alert-info').forEach((alert) => {
        setTimeout(() => {
            alert.style.transition = 'opacity 300ms ease';
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 320);
        }, 6000);
    });

    // 5. Reusable Confirmation Modal for Delete / Resolve Forms
    const modal        = document.getElementById('confirmModal');
    const modalTitle   = document.getElementById('confirmModalTitle');
    const modalMessage = document.getElementById('confirmModalMessage');
    const modalClose   = document.getElementById('confirmModalClose');
    const modalCancel  = document.getElementById('confirmModalCancel');
    const modalSubmit  = document.getElementById('confirmModalSubmit');
    let pendingForm    = null;

    function hideModal() {
        if (modal) modal.hidden = true;
        pendingForm = null;
    }

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (!modal) {
                if (!window.confirm(form.dataset.confirm || 'Are you sure?')) {
                    e.preventDefault();
                }
                return;
            }
            if (form.dataset.confirmed === 'true') {
                return;
            }
            e.preventDefault();
            pendingForm = form;
            modalTitle.textContent   = form.dataset.confirmTitle || 'Confirm Action';
            modalMessage.textContent = form.dataset.confirm || 'Are you sure you want to proceed?';
            modalSubmit.textContent  = form.dataset.confirmBtn || 'Confirm';
            modalSubmit.className    = 'btn ' + (form.dataset.confirmClass || 'btn-danger');
            modal.hidden = false;
        });
    });

    if (modalClose) modalClose.addEventListener('click', hideModal);
    if (modalCancel) modalCancel.addEventListener('click', hideModal);
    if (modal) {
        modal.addEventListener('click', (e) => {
            if (e.target === modal) hideModal();
        });
    }
    if (modalSubmit) {
        modalSubmit.addEventListener('click', () => {
            if (pendingForm) {
                pendingForm.dataset.confirmed = 'true';
                pendingForm.submit();
            }
        });
    }

    // 6. Production Entry Form: Dynamic Remaining Quantity Helper
    const woSelect      = document.getElementById('work_order_id');
    const producedInput = document.getElementById('produced_quantity');
    const remainingHint = document.getElementById('remainingHint');

    function updateRemainingHint() {
        if (!woSelect || !remainingHint) return;
        const opt = woSelect.options[woSelect.selectedIndex];
        if (!opt || !opt.dataset.remaining) {
            remainingHint.textContent = 'Select a work order to see remaining units.';
            if (producedInput) producedInput.removeAttribute('max');
            return;
        }
        const remaining = parseInt(opt.dataset.remaining, 10);
        const total     = parseInt(opt.dataset.total || '0', 10);
        const completed = parseInt(opt.dataset.completed || '0', 10);
        remainingHint.textContent = `Completed: ${completed} / ${total} units — Remaining allowed: ${remaining} units.`;
        if (producedInput) {
            producedInput.max = String(remaining);
        }
    }

    if (woSelect) {
        woSelect.addEventListener('change', updateRemainingHint);
        updateRemainingHint();
    }

    // 7. Prevent Accidental Double Submissions & Show Loading Spinner
    document.querySelectorAll('form[data-prevent-double-submit]').forEach((form) => {
        form.addEventListener('submit', () => {
            const btn = form.querySelector('button[type="submit"]');
            if (btn && !btn.disabled) {
                btn.disabled = true;
                btn.innerHTML = '<span class="btn-spinner" aria-hidden="true"></span><span>Processing...</span>';
            }
        });
    });

    // 8. Keyboard Accessibility: Escape closes modal/sidebar; "/" focuses search
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            if (modal && !modal.hidden) hideModal();
            closeSidebar();
        }
        if (e.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) {
            const searchInput = document.getElementById('search');
            if (searchInput) {
                e.preventDefault();
                searchInput.focus();
            }
        }
    });

    // 9. SCADA SVG Production Trend Area Chart
    document.querySelectorAll('[data-trend-chart]').forEach((container) => {
        let data = [];
        try { data = JSON.parse(container.dataset.trendChart || '[]'); } catch { data = []; }
        if (!data.length) {
            container.innerHTML = '<div class="empty-state">No production trend records available yet.</div>';
            return;
        }

        const W = 680, H = 230, padL = 48, padR = 20, padT = 18, padB = 34;
        const chartW = W - padL - padR;
        const chartH = H - padT - padB;
        const maxVal = Math.max(10, ...data.map((d) => Math.max(d.produced, d.rejected)));
        const stepX  = data.length > 1 ? chartW / (data.length - 1) : 0;

        const pt = (i, val) => ({
            x: data.length > 1 ? padL + i * stepX : padL + chartW / 2,
            y: padT + chartH - (val / maxVal) * chartH,
        });

        const prodPts = data.map((d, i) => pt(i, d.produced));
        const rejPts  = data.map((d, i) => pt(i, d.rejected));

        const linePath = (pts) => pts.map((p, i) => `${i === 0 ? 'M' : 'L'}${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' ');
        const areaPath = prodPts.length
            ? `${linePath(prodPts)} L${prodPts[prodPts.length - 1].x.toFixed(1)},${(padT + chartH).toFixed(1)} L${prodPts[0].x.toFixed(1)},${(padT + chartH).toFixed(1)} Z`
            : '';

        let gridSvg = '';
        for (let g = 0; g <= 4; g++) {
            const y = padT + (chartH / 4) * g;
            const v = Math.round(maxVal - (maxVal / 4) * g);
            gridSvg += `<line x1="${padL}" y1="${y}" x2="${W - padR}" y2="${y}" stroke="rgba(148,184,224,0.12)" stroke-dasharray="4 4"/>`;
            gridSvg += `<text x="${padL - 8}" y="${y + 4}" text-anchor="end" fill="#6E86A3" font-size="11">${v}</text>`;
        }

        let xLabels = '';
        let dotsSvg = '';
        data.forEach((d, i) => {
            const p = prodPts[i];
            const r = rejPts[i];
            xLabels += `<text x="${p.x.toFixed(1)}" y="${H - 10}" text-anchor="middle" fill="#9AAEC4" font-size="11">${escapeHtml(d.label)}</text>`;
            dotsSvg += `<circle class="trend-dot" data-idx="${i}" cx="${p.x.toFixed(1)}" cy="${p.y.toFixed(1)}" r="5" fill="#14B8A6" stroke="#090D16" stroke-width="2" style="cursor:pointer"/>`;
            dotsSvg += `<circle class="trend-dot" data-idx="${i}" cx="${r.x.toFixed(1)}" cy="${r.y.toFixed(1)}" r="3.5" fill="#F43F5E" stroke="#090D16" stroke-width="1.5" style="cursor:pointer"/>`;
        });

        container.innerHTML = `
            <svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Production Trend Chart">
                <defs>
                    <linearGradient id="sfAreaGrad" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#14B8A6" stop-opacity="0.38"/>
                        <stop offset="100%" stop-color="#14B8A6" stop-opacity="0.02"/>
                    </linearGradient>
                </defs>
                ${gridSvg}
                <path d="${areaPath}" fill="url(#sfAreaGrad)"/>
                <path d="${linePath(prodPts)}" fill="none" stroke="#14B8A6" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="${linePath(rejPts)}" fill="none" stroke="#F43F5E" stroke-width="2" stroke-dasharray="5 3" stroke-linecap="round"/>
                ${xLabels}
                ${dotsSvg}
            </svg>
            <div class="chart-tooltip"></div>
        `;

        const tooltip = container.querySelector('.chart-tooltip');
        container.querySelectorAll('.trend-dot').forEach((dot) => {
            dot.addEventListener('mouseenter', () => {
                const d = data[parseInt(dot.dataset.idx, 10)];
                if (!d || !tooltip) return;
                tooltip.innerHTML = `<strong>${escapeHtml(d.label)}</strong><br><span style="color:#5EEAD4">Produced: ${d.produced.toLocaleString()}</span><br><span style="color:#FDA4AF">Rejected: ${d.rejected.toLocaleString()}</span>`;
                tooltip.style.opacity = '1';
            });
            dot.addEventListener('mousemove', (ev) => {
                if (!tooltip) return;
                const rect = container.getBoundingClientRect();
                tooltip.style.left = Math.min(rect.width - 140, Math.max(8, ev.clientX - rect.left + 12)) + 'px';
                tooltip.style.top  = Math.max(8, ev.clientY - rect.top - 52) + 'px';
            });
            dot.addEventListener('mouseleave', () => {
                if (tooltip) tooltip.style.opacity = '0';
            });
        });
    });

    // 10. SCADA SVG Machine Status Donut Gauge
    document.querySelectorAll('[data-donut-chart]').forEach((container) => {
        let segs = [];
        try { segs = JSON.parse(container.dataset.donutChart || '[]'); } catch { segs = []; }
        const total = parseInt(container.dataset.donutTotal || '0', 10);
        const R = 66, C = 2 * Math.PI * R;
        let offset = 0;
        let arcs = '';

        if (total > 0) {
            segs.forEach((s) => {
                if (s.value <= 0) return;
                const len = (s.value / total) * C;
                arcs += `<circle cx="93" cy="93" r="${R}" fill="none" stroke="${s.color}" stroke-width="18" stroke-dasharray="${len.toFixed(2)} ${(C - len).toFixed(2)}" stroke-dashoffset="${(-offset).toFixed(2)}" transform="rotate(-90 93 93)"/>`;
                offset += len;
            });
        }

        container.innerHTML = `
            <svg viewBox="0 0 186 186" role="img" aria-label="Machine Status Donut">
                <circle cx="93" cy="93" r="${R}" fill="none" stroke="rgba(6,20,38,0.85)" stroke-width="18"/>
                ${arcs}
                <text x="93" y="88" text-anchor="middle" fill="#F1F5FC" font-size="28" font-weight="800">${total}</text>
                <text x="93" y="108" text-anchor="middle" fill="#9AAEC4" font-size="11" font-weight="600">MACHINES</text>
            </svg>
        `;
    });

    // 11. Reports Interactive Bar Chart
    document.querySelectorAll('[data-report-chart]').forEach((container) => {
        let data = [];
        try { data = JSON.parse(container.dataset.reportChart || '[]'); } catch { data = []; }
        if (!data.length) return;

        const rtype = container.dataset.reportType || 'daily';
        const barColor = rtype === 'rejected' ? '#F43F5E' : (rtype === 'downtime' ? '#F97316' : '#14B8A6');
        const W = 780, H = 220, padL = 50, padR = 16, padT = 16, padB = 38;
        const chartW = W - padL - padR;
        const chartH = H - padT - padB;
        const maxVal = Math.max(1, ...data.map((d) => d.value));
        const slotW  = chartW / data.length;
        const barW   = Math.min(44, Math.max(14, slotW * 0.56));

        let gridSvg = '';
        for (let g = 0; g <= 4; g++) {
            const y = padT + (chartH / 4) * g;
            const v = Math.round(maxVal - (maxVal / 4) * g);
            gridSvg += `<line x1="${padL}" y1="${y}" x2="${W - padR}" y2="${y}" stroke="rgba(148,184,224,0.12)" stroke-dasharray="4 4"/>`;
            gridSvg += `<text x="${padL - 8}" y="${y + 4}" text-anchor="end" fill="#6E86A3" font-size="11">${v}</text>`;
        }

        let barsSvg = '';
        data.forEach((d, i) => {
            const h = Math.max(3, (d.value / maxVal) * chartH);
            const x = padL + i * slotW + (slotW - barW) / 2;
            const y = padT + chartH - h;
            const shortLabel = d.label.length > 12 ? d.label.slice(0, 11) + '…' : d.label;
            barsSvg += `<rect class="rep-bar" data-idx="${i}" x="${x.toFixed(1)}" y="${y.toFixed(1)}" width="${barW.toFixed(1)}" height="${h.toFixed(1)}" rx="5" fill="${barColor}" fill-opacity="0.88" style="cursor:pointer"/>`;
            barsSvg += `<text x="${(x + barW / 2).toFixed(1)}" y="${H - 12}" text-anchor="middle" fill="#9AAEC4" font-size="10.5">${escapeHtml(shortLabel)}</text>`;
        });

        container.innerHTML = `
            <svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Report Bar Chart">
                ${gridSvg}
                ${barsSvg}
            </svg>
            <div class="chart-tooltip"></div>
        `;

        const tooltip = container.querySelector('.chart-tooltip');
        container.querySelectorAll('.rep-bar').forEach((bar) => {
            bar.addEventListener('mouseenter', () => {
                const d = data[parseInt(bar.dataset.idx, 10)];
                if (!d || !tooltip) return;
                const unit = rtype === 'downtime' ? ' min' : ' units';
                tooltip.innerHTML = `<strong>${escapeHtml(d.label)}</strong><br><span style="color:${barColor}">${d.value.toLocaleString()}${unit}</span>`;
                tooltip.style.opacity = '1';
            });
            bar.addEventListener('mousemove', (ev) => {
                if (!tooltip) return;
                const rect = container.getBoundingClientRect();
                tooltip.style.left = Math.min(rect.width - 140, Math.max(8, ev.clientX - rect.left + 12)) + 'px';
                tooltip.style.top  = Math.max(8, ev.clientY - rect.top - 48) + 'px';
            });
            bar.addEventListener('mouseleave', () => {
                if (tooltip) tooltip.style.opacity = '0';
            });
        });
    });

    // Apply initial theme label & chart colors after charts render
    syncThemeLabel();

    // 12. Subtle KPI Count-Up Animation (respects reduced motion)
    if (!prefersReduced) {
        document.querySelectorAll('.kpi-value').forEach((el) => {
            const firstNode = el.firstChild;
            if (!firstNode || firstNode.nodeType !== Node.TEXT_NODE) return;
            const raw = firstNode.textContent.trim();
            if (!/^\d{1,3}(,\d{3})*$/.test(raw)) return;
            const target = parseInt(raw.replace(/,/g, ''), 10);
            if (!target || target <= 0) return;
            const trailingSpace = /\s$/.test(firstNode.textContent) ? ' ' : '';
            const duration = 420;
            const start = performance.now();
            const step = (now) => {
                const progress = Math.min(1, (now - start) / duration);
                const eased = 1 - Math.pow(1 - progress, 3);
                firstNode.textContent = Math.round(target * eased).toLocaleString() + trailingSpace;
                if (progress < 1) requestAnimationFrame(step);
            };
            requestAnimationFrame(step);
        });
    }
});
