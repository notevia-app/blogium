/* Blogium: sayfa içeriğini değiştirmeden 3'lü sayfa numarası gruplarını kaydırır. */
(() => {
  'use strict';
  const size = 3;
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

  function initOne(nav) {
    if (!nav || nav.dataset.bpInitialized === 'true') return;
    const total = Number(nav.dataset.bpTotal);
    const current = Number(nav.dataset.bpCurrent);
    const groups = Math.ceil(total / size);
    let selected = Number(nav.dataset.bpGroup);
    let busy = false;

    if (!Number.isSafeInteger(total) || total < 2 || !Number.isSafeInteger(current) ||
        !Number.isSafeInteger(selected) || selected < 0 || selected >= groups) return;

    const track = nav.querySelector('.bp-track');
    const before = nav.querySelector('.bp-ellipsis--before');
    const after = nav.querySelector('.bp-ellipsis--after');
    const prev = nav.querySelector('.bp-prev');
    const next = nav.querySelector('.bp-next');
    const announcement = nav.querySelector('.bp-announcement');
    const template = nav.dataset.bpUrlTemplate;
    if (!track || !before || !after || !prev || !next || !template) return;
    nav.dataset.bpInitialized = 'true';

    function urlFor(page) { return template.replace('__PAGE__', String(page)); }

    function updateArrow(link, enabled, target) {
      link.classList.toggle('is-disabled', !enabled);
      if (enabled) {
        link.href = urlFor(target);
        link.removeAttribute('aria-disabled');
        link.removeAttribute('tabindex');
      } else {
        link.removeAttribute('href');
        link.setAttribute('aria-disabled', 'true');
        link.setAttribute('tabindex', '-1');
      }
    }

    function updateControls() {
      const hasPrevious = selected > 0;
      const hasNext = selected < groups - 1;
      before.classList.toggle('is-hidden', !hasPrevious);
      after.classList.toggle('is-hidden', !hasNext);
      updateArrow(prev, hasPrevious, (selected - 1) * size + 1);
      updateArrow(next, hasNext, (selected + 1) * size + 1);
      nav.dataset.bpGroup = String(selected);
      const first = selected * size + 1;
      const last = Math.min(total, first + size - 1);
      if (announcement) announcement.textContent = `${first} ile ${last} arasındaki sayfa numaraları gösteriliyor`;
    }

    function makeGroup(groupIndex) {
      const group = document.createElement('div');
      group.className = 'bp-group';
      const first = groupIndex * size + 1;
      const last = Math.min(total, first + size - 1);
      for (let page = first; page <= last; page++) {
        const a = document.createElement('a');
        a.className = 'bp-number';
        a.textContent = String(page);
        a.href = urlFor(page);
        a.setAttribute('aria-label', `${page}. sayfa`);
        if (page === current) {
          a.classList.add('is-active');
          a.setAttribute('aria-current', 'page');
        }
        group.appendChild(a);
      }
      return group;
    }

    function slide(direction) {
      const target = selected + direction;
      if (busy || target < 0 || target >= groups) return;
      const previousGroup = track.querySelector('.bp-group');
      if (!previousGroup) return;
      const newGroup = makeGroup(target);
      const finish = () => {
        previousGroup.remove();
        track.style.transition = 'none';
        track.style.transform = 'translateX(0)';
        selected = target;
        busy = false;
        updateControls();
      };

      busy = true;
      if (reducedMotion.matches) {
        track.replaceChildren(newGroup);
        selected = target;
        busy = false;
        updateControls();
        return;
      }

      previousGroup.setAttribute('aria-hidden', 'true');
      previousGroup.querySelectorAll('a').forEach(a => a.tabIndex = -1);
      if (direction > 0) {
        track.appendChild(newGroup);
        track.style.transition = 'none';
        track.style.transform = 'translateX(0)';
      } else {
        track.insertBefore(newGroup, previousGroup);
        track.style.transition = 'none';
        track.style.transform = 'translateX(-100%)';
      }
      // Başlangıç pozisyonunu tarayıcıya uygulat, sonra yatay geçişi başlat.
      void track.offsetWidth;
      track.style.transition = 'transform 330ms cubic-bezier(.22,1,.36,1)';
      track.style.transform = direction > 0 ? 'translateX(-100%)' : 'translateX(0)';
      let finished = false;
      let timer;
      const done = (event) => {
        if (event && (event.target !== track || event.propertyName !== 'transform')) return;
        if (finished) return;
        finished = true;
        track.removeEventListener('transitionend', done);
        window.clearTimeout(timer);
        finish();
      };
      track.addEventListener('transitionend', done);
      timer = window.setTimeout(done, 500);
    }

    nav.addEventListener('click', event => {
      const arrow = event.target.closest('[data-bp-direction]');
      if (!arrow || !nav.contains(arrow)) return;
      event.preventDefault();
      if (busy) return;
      slide(Number(arrow.dataset.bpDirection));
    });
  }

  function init(root = document) {
    if (root.matches && root.matches('.blogium-pagination')) initOne(root);
    if (root.querySelectorAll) root.querySelectorAll('.blogium-pagination').forEach(initOne);
  }
  window.BlogiumPagination = { init };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => init(), { once: true });
  else init();
})();
