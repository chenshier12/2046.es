(() => {
    'use strict';
    const share = document.querySelector('#share');
    const styles = getComputedStyle(document.documentElement);
    const sans = styles.getPropertyValue('--sans').trim();
    const serif = styles.getPropertyValue('--serif').trim();
    let trigger;
    share.addEventListener('close', () => trigger?.focus({preventScroll: true}));
    function outside(event) {
        const bounds = share.getBoundingClientRect();
        return event.target === share && (event.clientX < bounds.left || event.clientX > bounds.right
            || event.clientY < bounds.top || event.clientY > bounds.bottom);
    }
    let startedOutside = false;
    share.addEventListener('pointerdown', event => { startedOutside = outside(event); });
    share.addEventListener('click', event => {
        if (startedOutside && outside(event)) share.close();
        startedOutside = false;
    });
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
    const characters = typeof Intl.Segmenter === 'function' ? new Intl.Segmenter(undefined, {granularity: 'grapheme'}) : null;
    const graphemes = value => characters ? Array.from(characters.segment(value), item => item.segment) : Array.from(value);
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
            text.value = '';
            for (const character of graphemes(article.selected || article.body)) {
                if (text.value.length + character.length > text.maxLength) break;
                text.value += character;
            }
            editor.hidden = true;
            link.hidden = true;
            cover.checked = false;
            coverLabel.hidden = !article.cover;
            system.hidden = typeof navigator.share !== 'function';
            status.textContent = '';
            share.querySelectorAll('[data-card]').forEach(option => option.setAttribute('aria-pressed', 'false'));
            trigger = button;
            share.showModal();
        });
    });

    function wrapLines(ctx, content, width) {
        const lines = [];
        for (const paragraph of content.replace(/\r/g, '').split('\n')) {
            let line = '';
            for (const character of graphemes(paragraph)) {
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
    function fitLines(ctx, content, width, maxHeight, font, minSize, maxSize) {
        let lines;
        let count;
        let leading;
        for (let size = maxSize; size >= minSize; size -= 2) {
            ctx.font = font(size);
            leading = Math.ceil(size * 1.4);
            count = Math.floor(maxHeight / leading);
            lines = wrapLines(ctx, content, width);
            if (lines.length <= count) break;
        }
        const clipped = lines.length > count;
        const output = lines.slice(0, count);
        if (clipped && output.length) {
            const last = graphemes(output.at(-1).trimEnd());
            while (last.length && ctx.measureText(last.join('') + '…').width > width) last.pop();
            output[output.length - 1] = last.join('') + '…';
        }
        return {output, leading, clipped};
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
        ctx.font = '26px ' + sans;
        ctx.fillText('笔记空间', 80, 165);
        ctx.font = '29px ' + sans;
        ctx.fillText(data.date, 80, height - 90);
        let y = 206;
        if (image) {
            const factor = Math.min(920 / image.width, 290 / image.height);
            ctx.drawImage(image, 80, y, image.width * factor, image.height * factor);
            y += image.height * factor + 46;
        }
        let titleClipped = false;
        if (data.title) {
            const title = fitLines(ctx, data.title, 920, 160, size => 'bold ' + size + 'px ' + sans, 36, 54);
            title.output.forEach(line => ctx.fillText(line, 80, y += title.leading));
            titleClipped = title.clipped;
            y += 24;
        }
        const body = fitLines(ctx, quote.hidden ? data.body : text.value, 920, height - 250 - y, size => size + 'px ' + serif, 28, 38);
        body.output.forEach(line => ctx.fillText(line, 80, y += body.leading));
        if (titleClipped || body.clipped) {
            status.textContent += ' 超出图片容量的文字已用省略号标记，可切换比例或缩短摘录。';
        } else if (image) {
            status.textContent = '';
        }
        try {
            drawQR(ctx, new URL(data.url).href, 830, height - 246, 180);
            save.disabled = false;
        } catch {
            status.textContent = '无法生成文章二维码，请复制链接分享。';
        }
    }
    share.querySelectorAll('[data-card]').forEach(button => button.addEventListener('click', () => {
        share.querySelectorAll('[data-card]').forEach(option => option.setAttribute('aria-pressed', String(option === button)));
        editor.hidden = false;
        quote.hidden = button.dataset.card !== 'quote';
        render();
    }));
    for (const field of [text, palette, ratio, cover]) field.addEventListener('input', render);
    share.addEventListener('close', () => { renderNumber++; });
    share.querySelector('[data-copy]').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(article.url);
            link.hidden = true;
            status.textContent = '已复制';
        } catch {
            link.hidden = false;
            link.querySelector('input').value = article.url;
            link.querySelector('input').focus();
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
