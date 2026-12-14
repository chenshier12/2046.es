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
        if (img.closest('a') || !img.src) return;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'inline-image';
        button.setAttribute('aria-label', img.alt ? '查看图片 · ' + img.alt : '查看图片');
        img.before(button);
        button.append(img);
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
            src: item.href || item.querySelector('img').src,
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

    const share = document.querySelector('#share');
    const openShare = restoreOnClose(share);
    const editor = share.querySelector('[data-editor]');
    const quote = share.querySelector('[data-quote]');
    const text = quote.querySelector('textarea');
    const palette = share.querySelector('[data-palette]');
    const ratio = share.querySelector('[data-ratio]');
    const cover = share.querySelector('[data-cover]');
    const coverLabel = share.querySelector('[data-cover-label]');
    const canvas = share.querySelector('canvas');
    const save = share.querySelector('[data-save]');
    const status = share.querySelector('[role=status]');
    const system = share.querySelector('[data-system]');
    const link = share.querySelector('.share-link');
    let article;
    let renderNumber = 0;
    let selectionBeforeClick = '';
    function selectedIn(entry) {
        const selection = getSelection();
        return selection && entry.contains(selection.anchorNode) && entry.contains(selection.focusNode) ? selection.toString().trim() : '';
    }
    document.querySelectorAll('[data-share]').forEach(button => {
        button.addEventListener('pointerdown', () => { selectionBeforeClick = selectedIn(button.closest('.entry-body') || button.closest('.entry').querySelector('.entry-body')); });
        button.addEventListener('click', () => {
            const entry = button.closest('.entry');
            const body = entry.querySelector('.entry-body');
            const image = body.querySelector('img');
            article = {
                ...button.dataset,
                cover: button.dataset.cover || image?.src || '',
                body: body.innerText.trim(),
                selected: selectedIn(body) || selectionBeforeClick,
            };
            selectionBeforeClick = '';
            text.value = (article.selected || article.body).slice(0, 1600);
            editor.hidden = true;
            link.hidden = true;
            cover.checked = false;
            coverLabel.hidden = !article.cover;
            system.hidden = typeof navigator.share !== 'function';
            status.textContent = '';
            openShare(button);
        });
    });

    function wrapLines(ctx, content, width) {
        const lines = [];
        const segmenter = typeof Intl.Segmenter === 'function' ? new Intl.Segmenter(undefined, {granularity: 'grapheme'}) : null;
        for (const paragraph of content.replace(/\r/g, '').split('\n')) {
            let line = '';
            const characters = segmenter ? [...segmenter.segment(paragraph)].map(item => item.segment) : Array.from(paragraph);
            for (const character of characters) {
                if (line && ctx.measureText(line + character).width > width) {
                    lines.push(line);
                    line = '';
                }
                line += character;
            }
            lines.push(line);
        }
        return lines;
    }
    function drawQR(ctx, url, x, y, size) {
        const qr = qrcode(0, 'M');
        qr.addData(url);
        qr.make();
        const count = qr.getModuleCount();
        const pixel = Math.floor(size / (count + 8));
        ctx.fillStyle = '#fff';
        ctx.fillRect(x, y, (count + 8) * pixel, (count + 8) * pixel);
        ctx.fillStyle = '#111';
        for (let row = 0; row < count; row++) {
            for (let column = 0; column < count; column++) {
                if (qr.isDark(row, column)) ctx.fillRect(x + (column + 4) * pixel, y + (row + 4) * pixel, pixel, pixel);
            }
        }
    }
    async function loadCover(url) {
        const image = new Image();
        image.crossOrigin = 'anonymous';
        image.src = url;
        await image.decode();
        return image;
    }
    async function render() {
        const number = ++renderNumber;
        const data = article;
        const dark = palette.value === 'ink';
        const height = ratio.value === 'portrait' ? 1440 : 1080;
        save.disabled = true;
        status.textContent = '';
        let image;
        if (cover.checked) {
            status.textContent = '正在加载配图…';
            try {
                image = await loadCover(data.cover);
            } catch {
                if (number !== renderNumber) return;
                cover.checked = false;
                status.textContent = '无法使用配图，已改用文字。';
            }
        }
        if (number !== renderNumber || !share.open) return;
        canvas.width = 1080;
        canvas.height = height;
        const ctx = canvas.getContext('2d');
        const ink = dark ? '#eee9dc' : '#242422';
        ctx.fillStyle = dark ? '#20211f' : '#f8f7f3';
        ctx.fillRect(0, 0, canvas.width, height);
        ctx.fillStyle = ink;
        ctx.font = 'bold 62px Georgia, serif';
        ctx.fillText('2046.', 80, 125);
        ctx.font = '29px system-ui, sans-serif';
        ctx.fillText(data.date, 80, height - 90);
        let y = 206;
        if (image) {
            const factor = Math.min(920 / image.width, 290 / image.height);
            ctx.drawImage(image, 80, y, image.width * factor, image.height * factor);
            y += image.height * factor + 46;
        }
        if (data.title) {
            ctx.font = 'bold 54px system-ui, sans-serif';
            const title = wrapLines(ctx, data.title, 920);
            title.slice(0, 2).forEach((line, index) => ctx.fillText(line + (index === 1 && title.length > 2 ? '…' : ''), 80, y += 65, 920));
            y += 24;
        }
        ctx.font = '38px "Songti SC", Georgia, serif';
        const lines = wrapLines(ctx, quote.hidden ? data.body : text.value, 920);
        const capacity = Math.max(0, Math.floor((height - 280 - y) / 55));
        lines.slice(0, capacity).forEach((line, index) => {
            ctx.fillText(line + (index === capacity - 1 && lines.length > capacity ? '…' : ''), 80, y += 55, 920);
        });
        if (lines.length > capacity && !quote.hidden) {
            status.textContent += ' 图片高度有限，超出部分已用省略号标记。可缩短摘录或切换比例。';
        }
        try {
            drawQR(ctx, new URL(data.url).href, 830, height - 246, 180);
            save.disabled = false;
        } catch {
            status.textContent = '无法生成文章二维码，请复制链接分享。';
        }
    }
    share.querySelectorAll('[data-card]').forEach(button => button.addEventListener('click', () => {
        editor.hidden = false;
        quote.hidden = button.dataset.card !== 'quote';
        render();
    }));
    for (const field of [text, palette, ratio, cover]) field.addEventListener('input', render);
    share.addEventListener('close', () => { renderNumber++; });
    share.querySelector('[data-copy]').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(article.url);
            status.textContent = '已复制文章链接。';
        } catch {
            link.hidden = false;
            link.querySelector('input').value = article.url;
            link.querySelector('input').select();
            status.textContent = '请选择并复制文章链接。';
        }
    });
    system.addEventListener('click', async () => {
        try { await navigator.share({title: article.title, url: article.url}); }
        catch (error) { if (error.name !== 'AbortError') status.textContent = '无法使用系统分享，请复制链接。'; }
    });
    save.addEventListener('click', () => {
        try {
            canvas.toBlob(blob => {
                if (!blob) {
                    status.textContent = '无法保存图片，请重试。';
                    return;
                }
                const url = URL.createObjectURL(blob);
                const download = document.createElement('a');
                download.href = url;
                download.download = '2046.png';
                download.click();
                setTimeout(() => URL.revokeObjectURL(url), 30000);
                status.textContent = '已请求保存 PNG。';
            }, 'image/png');
        } catch {
            status.textContent = '无法保存配图，请取消配图后重试。';
        }
    });
})();
