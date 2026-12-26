/* Blogium kaydırmalı sayfalama v3.
 * Oklar sadece üçlü sayı gruplarını kaydırır; yazılar ancak bir SAYI seçilince değişir.
 * Tıklamalar belge düzeyinde yakalandığı için AJAX ile eklenen sayfalama da çalışır.
 */
(() => {
  'use strict';
  const SIZE = 3;
  const states = new WeakMap();
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

  function findParts(nav) {
    return {
      track: nav.querySelector('.bp-track'),
      before: nav.querySelector('.bp-ellipsis--before'),
      after: nav.querySelector('.bp-ellipsis--after'),
      prev: nav.querySelector('.bp-prev'),
      next: nav.querySelector('.bp-next'),
      announcement: nav.querySelector('.bp-announcement')
    };
  }

  function initOne(nav) {
    if (!nav) return null;
    const existing = states.get(nav);
    if (existing) return existing;

    const total = Number(nav.dataset.bpTotal);
    const current = Number(nav.dataset.bpCurrent);
    const groupCount = Math.ceil(total / SIZE);
    const selected = Number(nav.dataset.bpGroup);
    const template = nav.dataset.bpUrlTemplate || '';
    const p = findParts(nav);
    if (!Number.isSafeInteger(total) || total <= 1 || !Number.isSafeInteger(current)
        || current < 1 || current > total || !Number.isSafeInteger(selected)
        || selected < 0 || selected >= groupCount || !template.includes('__PAGE__')
        || !p.track || !p.track.querySelector('.bp-group') || !p.before || !p.after
        || !p.prev || !p.next) return null;

    const state = { nav, ...p, total, current, groupCount, selected, template, busy: false };
    states.set(nav, state);
    nav.dataset.bpInitialized = 'true';
    updateControls(state);
    return state;
  }

  function urlFor(s, page) {
    // Relative '?' links on category/saved/liked pages remain relative to their own URL.
    // Filtered home pages contain an absolute /filtre/:slug template.
    const target = s.template.replace('__PAGE__', String(page));
    if (page === 1 && target.startsWith('/filtre/')) {
      const [path, query = ''] = target.split('?');
      const params = query.split('&').filter(param => param && param !== 'page=1');
      return path + (params.length ? '?' + params.join('&') : '');
    }
    return target;
  }

  function updateArrow(link, enabled, target) {
    link.classList.toggle('is-disabled', !enabled);
    if (enabled) {
      link.setAttribute('href', target);
      link.removeAttribute('aria-disabled');
      link.removeAttribute('tabindex');
    } else {
      link.removeAttribute('href');
      link.setAttribute('aria-disabled', 'true');
      link.setAttribute('tabindex', '-1');
    }
  }

  function updateControls(s) {
    const first = s.selected * SIZE + 1;
    const last = Math.min(s.total, first + SIZE - 1);
    const previous = s.selected > 0;
    const next = s.selected < s.groupCount - 1;
    s.before.classList.toggle('is-hidden', !previous);
    s.after.classList.toggle('is-hidden', !next);
    updateArrow(s.prev, previous, urlFor(s, Math.max(1, first - SIZE)));
    updateArrow(s.next, next, urlFor(s, last + 1));
    s.nav.dataset.bpGroup = String(s.selected);
    if (s.announcement) {
      s.announcement.textContent = `${first}–${last} arasındaki sayfa numaraları gösteriliyor`;
    }
  }

  function makeGroup(s, selected) {
    const group = document.createElement('div');
    group.className = 'bp-group';
    const first = selected * SIZE + 1;
    for (let i = first; i <= Math.min(first + SIZE - 1, s.total); i++) {
      const a = document.createElement('a');
      a.className = 'bp-number';
      a.href = urlFor(s, i);
      a.textContent = String(i);
      a.setAttribute('aria-label', `${i}. sayfa`);
      if (i === s.current) {
        a.classList.add('is-active');
        a.setAttribute('aria-current', 'page');
      }
      group.appendChild(a);
    }
    return group;
  }

  function slide(s, direction) {
    const target = s.selected + direction;
    if (s.busy || (direction !== 1 && direction !== -1)
        || target < 0 || target >= s.groupCount) return;

    const oldGroup = s.track.querySelector('.bp-group');
    if (!oldGroup) return;
    const nextGroup = makeGroup(s, target);
    s.busy = true;

    const finish = () => {
      if (!nextGroup.isConnected) return;
      oldGroup.remove();
      s.track.style.transition = 'none';
      s.track.style.transform = 'translateX(0)';
      oldGroup.removeAttribute('aria-hidden');
      s.selected = target;
      s.busy = false;
      updateControls(s);
    };

    if (reducedMotion.matches) {
      s.track.replaceChildren(nextGroup);
      s.selected = target;
      s.busy = false;
      updateControls(s);
      return;
    }

    oldGroup.setAttribute('aria-hidden', 'true');
    oldGroup.querySelectorAll('a').forEach(a => { a.tabIndex = -1; });
    if (direction === 1) {
      s.track.append(nextGroup);
      s.track.style.transition = 'none';
      s.track.style.transform = 'translateX(0)';
    } else {
      s.track.prepend(nextGroup);
      s.track.style.transition = 'none';
      s.track.style.transform = 'translateX(-100%)';
    }
    // Reflow: the browser must paint the start position before sliding.
    void s.track.offsetWidth;
    s.track.style.transition = 'transform 350ms cubic-bezier(.22,1,.36,1)';
    s.track.style.transform = direction === 1 ? 'translateX(-100%)' : 'translateX(0)';

    let completed = false;
    const done = e => {
      if (e && (e.target !== s.track || e.propertyName !== 'transform')) return;
      if (completed) return;
      completed = true;
      s.track.removeEventListener('transitionend', done);
      clearTimeout(fallback);
      finish();
    };
    s.track.addEventListener('transitionend', done);
    const fallback = setTimeout(done, 550);
  }

  // Event delegation is essential: index.php replaces pagination markup after AJAX.
  // Anchors are still valid no-JS fallbacks, but when JS is active arrows NEVER navigate.
  document.addEventListener('click', event => {
    const origin = event.target instanceof Element ? event.target : event.target.parentElement;
    const arrow = origin && origin.closest('.blogium-pagination [data-bp-direction]');
    if (!arrow) return;
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const nav = arrow.closest('.blogium-pagination');
    const state = initOne(nav);
    if (!state) return;
    event.preventDefault();
    slide(state, Number(arrow.dataset.bpDirection));
  }, true);

  function init(root = document) {
    if (root.matches && root.matches('.blogium-pagination')) initOne(root);
    if (root.querySelectorAll) root.querySelectorAll('.blogium-pagination').forEach(initOne);
  }
  window.BlogiumPagination = { init };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => init(), { once: true });
  } else {
    init();
  }
})();
