(() => {
    'use strict';
    const root = document.documentElement;
    const mode = document.querySelector('#mode');
    const preference = matchMedia('(prefers-color-scheme: dark)');
    const isDark = () => (root.dataset.mode || (preference.matches ? 'dark' : 'light')) === 'dark';
    const updateMode = () => mode.setAttribute('aria-pressed', String(isDark()));
    updateMode();
    preference.addEventListener('change', updateMode);
    mode.addEventListener('click', () => {
        root.dataset.mode = isDark() ? 'light' : 'dark';
        try { localStorage.setItem('2046-mode', root.dataset.mode); } catch {}
        updateMode();
    });

    const menu = document.querySelector('.menu-toggle');
    const navigation = document.querySelector('#site-nav');
    menu.addEventListener('click', () => {
        menu.setAttribute('aria-expanded', String(navigation.toggleAttribute('data-open')));
    });
    navigation.addEventListener('keydown', event => {
        if (event.key === 'Escape' && navigation.hasAttribute('data-open')) {
            navigation.removeAttribute('data-open');
            menu.setAttribute('aria-expanded', 'false');
            menu.focus();
        }
    });
    let readingSize = 1.15;
    document.querySelectorAll('[data-reading]').forEach(button => button.addEventListener('click', () => {
        readingSize = Math.max(1, Math.min(2, readingSize + Number(button.dataset.reading) * .1));
        root.style.setProperty('--reading-size', readingSize + 'rem');
    }));

    function restoreOnClose(dialog) {
        let trigger;
        dialog.addEventListener('close', () => trigger?.focus({preventScroll: true}));
        return element => {
            trigger = element;
            dialog.showModal();
        };
    }

    const lightbox = document.querySelector('#images');
    const openImage = restoreOnClose(lightbox);
    const picture = lightbox.querySelector('img');
    const frame = lightbox.querySelector('figure');
    const zoom = lightbox.querySelector('[data-zoom]');
    let images = [];
    let currentImage = 0;
    function setZoom(value) {
        picture.classList.toggle('zoom', value);
        zoom.setAttribute('aria-pressed', String(value));
        zoom.textContent = value ? '缩小' : '放大';
    }
    function showImage(index) {
        currentImage = (index + images.length) % images.length;
        picture.src = images[currentImage].src;
        picture.alt = images[currentImage].alt;
        setZoom(false);
        frame.scrollTo(0, 0);
        const status = lightbox.querySelector('[role=status]');
        status.textContent = `${currentImage + 1} / ${images.length}`;
        picture.onerror = () => { status.textContent = '图片加载失败。'; };
        lightbox.querySelector('[data-prev]').disabled = images.length < 2;
        lightbox.querySelector('[data-next]').disabled = images.length < 2;
    }
    document.querySelectorAll('.entry-body table').forEach(table => {
        if (table.closest('.wp-block-table')) return;
        const wrapper = document.createElement('div');
        wrapper.className = 'table-scroll';
        table.before(wrapper);
        wrapper.append(table);
    });
    document.querySelectorAll('.entry-body img').forEach(img => {
        if (img.closest('a, button, .wp-lightbox-container') || !img.src) return;
        const media = img.closest('picture') || img;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'inline-image';
        button.setAttribute('aria-label', img.alt ? '查看图片 · ' + img.alt : '查看图片');
        media.before(button);
        button.append(media);
    });
    document.addEventListener('click', event => {
        const gridLink = event.target.closest('[data-image]');
        const inlineButton = event.target.closest('.inline-image');
        if ((!gridLink && !inlineButton) || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        const trigger = gridLink || inlineButton;
        const items = gridLink
            ? [...gridLink.closest('.gallery-grid').querySelectorAll('[data-image]')]
            : [...inlineButton.closest('.entry-body').querySelectorAll('.inline-image')];
        images = items.map(item => ({
            src: item.href || item.querySelector('img').currentSrc || item.querySelector('img').src,
            alt: item.dataset.alt || item.querySelector('img')?.alt || '',
        }));
        showImage(items.indexOf(trigger));
        openImage(trigger);
    });
    lightbox.querySelector('[data-prev]').onclick = () => showImage(currentImage - 1);
    lightbox.querySelector('[data-next]').onclick = () => showImage(currentImage + 1);
    zoom.onclick = () => setZoom(!picture.classList.contains('zoom'));
    lightbox.addEventListener('keydown', event => {
        if (picture.classList.contains('zoom') || images.length < 2) return;
        if (event.key === 'ArrowLeft') showImage(currentImage - 1);
        if (event.key === 'ArrowRight') showImage(currentImage + 1);
    });
    let touchStart;
    frame.addEventListener('touchstart', event => { touchStart = event.changedTouches[0]; }, {passive: true});
    frame.addEventListener('touchend', event => {
        if (!touchStart || picture.classList.contains('zoom') || images.length < 2) return;
        const end = event.changedTouches[0];
        const distance = end.clientX - touchStart.clientX;
        if (Math.abs(distance) > 40 && Math.abs(distance) > Math.abs(end.clientY - touchStart.clientY)) {
            showImage(currentImage + (distance < 0 ? 1 : -1));
        }
    }, {passive: true});

    const likes = [...document.querySelectorAll('[data-like]')];
    const endpoint = window.nb2046.likes;
    let savingLike = false;
    function applyLikes(states) {
        for (const button of likes) {
            const state = states[button.dataset.like];
            if (!state) continue;
            button.setAttribute('aria-pressed', String(state.liked));
            button.querySelector('[aria-hidden]').textContent = state.liked ? '♥' : '♡';
            button.querySelector('[data-count]').textContent = state.count;
            button.querySelector('.screen-reader-text').textContent = state.liked ? '取消点赞' : '点赞';
            button.disabled = false;
        }
    }
    async function readLikes() {
        if (!endpoint || !likes.length || savingLike) return;
        const ids = [...new Set(likes.map(button => button.dataset.like))];
        for (let index = 0; index < ids.length; index += 30) {
            const url = new URL(endpoint);
            url.searchParams.set('ids', ids.slice(index, index + 30).join(','));
            try {
                const response = await fetch(url, {cache: 'no-store'});
                if (!response.ok) throw new Error();
                const states = await response.json();
                if (!savingLike) applyLikes(states);
            } catch {
                for (const button of likes) {
                    if (button.disabled) button.parentElement.querySelector('[data-like-status]').textContent = '暂时无法读取点赞。';
                }
            }
        }
    }
    likes.forEach(button => button.addEventListener('click', async () => {
        if (savingLike) return;
        savingLike = true;
        button.disabled = true;
        const status = button.parentElement.querySelector('[data-like-status]');
        status.textContent = '';
        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'X-2046-Request': 'like'},
                body: JSON.stringify({id: Number(button.dataset.like), liked: button.getAttribute('aria-pressed') !== 'true'}),
            });
            if (!response.ok) throw new Error();
            applyLikes(await response.json());
        } catch {
            status.textContent = '未能保存点赞，请重试。';
        } finally {
            button.disabled = false;
            savingLike = false;
        }
    }));
    readLikes();
    window.addEventListener('pageshow', event => { if (event.persisted) readLikes(); });

    const form = document.querySelector('#commentform');
    if (form) {
        const field = form.querySelector('#comment');
        const key = '2046-comment-' + form.querySelector('[name=comment_post_ID]').value;
        try {
            field.value ||= sessionStorage.getItem(key) || '';
            field.addEventListener('input', () => sessionStorage.setItem(key, field.value));
            if (document.querySelector('.comment-awaiting-moderation') || location.hash.startsWith('#comment-')) {
                sessionStorage.removeItem(key);
                field.value = '';
            }
        } catch {}
    }

})();
