const selector = 'canvas[data-study-pdf-preview]';
const readerSelector = '[data-study-pdf-reader]';
const readers = new Map();
const records = new Map();
const byCard = new Map();
const maxActive = 2;
let active = 0;
let scheduled = false;
let renderer;

const observer = new IntersectionObserver(entries => {
    for (const { target, isIntersecting } of entries) {
        const record = byCard.get(target);
        if (record) record.visible = isIntersecting;
    }
    pump();
});

function engine() {
    renderer ??= Promise.all([
        import('pdfjs-dist/legacy/build/pdf.mjs'),
        import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url'),
    ]).then(([pdf, worker]) => {
        pdf.GlobalWorkerOptions.workerSrc = worker.default;

        return pdf;
    });

    return renderer;
}

function sync() {
    scheduled = false;
    syncReaders();

    for (const [canvas, record] of records) {
        if (canvas.isConnected && canvas.dataset.studyPdfPreview === record.source) continue;
        records.delete(canvas);
        if (byCard.get(record.card) === record) {
            byCard.delete(record.card);
            observer.unobserve(record.card);
        }
        record.renderTask?.cancel();
        dispose(record);
    }

    for (const canvas of document.querySelectorAll(selector)) {
        if (records.has(canvas)) continue;
        const card = canvas.closest('[data-study-pdf-card]');
        if (!card) continue;

        const record = { canvas, card, source: canvas.dataset.studyPdfPreview };
        records.set(canvas, record);
        byCard.set(card, record);
        observer.observe(card);
    }

    pump();
}

function dispose(record) {
    if (record.loading && !record.disposal) {
        record.disposal = record.loading.destroy().catch(() => {});
    }
    return record.disposal;
}

function pump() {
    for (const record of records.values()) {
        if (active >= maxActive) break;
        if (!record.visible || record.started) continue;

        record.started = true;
        active++;
        preview(record).finally(() => {
            active--;
            pump();
        });
    }
}

async function preview(record) {
    let timeout;
    try {
        const { source, canvas, card } = record;
        const url = new URL(source, window.location.href);
        if (url.origin !== window.location.origin) return;
        const pdf = await engine();
        if (records.get(canvas) !== record || !canvas.isConnected) return;

        record.loading = loadPdf(pdf, url);
        timeout = window.setTimeout(() => {
            record.renderTask?.cancel();
            dispose(record);
        }, 12_000);

        const document = await record.loading.promise;
        const page = await document.getPage(1);
        if (records.get(canvas) !== record || !canvas.isConnected) return;
        const size = page.getViewport({ scale: 1 });
        const targetWidth = Math.min(640, Math.max(320, card.clientWidth * Math.min(window.devicePixelRatio || 1, 2)));
        const scale = Math.min(targetWidth / size.width, 920 / size.height, 3);
        if (!Number.isFinite(scale) || scale <= 0) return;
        const viewport = page.getViewport({ scale });
        canvas.width = Math.max(1, Math.ceil(viewport.width));
        canvas.height = Math.max(1, Math.ceil(viewport.height));

        record.renderTask = page.render({
            canvas,
            viewport,
            annotationMode: pdf.AnnotationMode.DISABLE,
            background: '#ffffff',
        });
        await record.renderTask.promise;
        if (records.get(canvas) !== record || !canvas.isConnected) return;

        canvas.hidden = false;
        const metadata = card.querySelector('[data-study-pdf-meta]');
        if (metadata) {
            metadata.textContent = document.numPages + (document.numPages === 1 ? ' page' : ' pages');
            metadata.hidden = false;
        }
    } catch {
        // The card's PDF icon and authorized full-view link remain usable.
    } finally {
        window.clearTimeout(timeout);
        record.renderTask = null;
        await dispose(record);
    }
}

function loadPdf(pdf, url) {
    return pdf.getDocument({
        url: url.href,
        disableStream: true,
        disableAutoFetch: true,
        isEvalSupported: false,
        enableXfa: false,
        useWasm: false,
        maxImageSize: 12_000_000,
        canvasMaxAreaInBytes: 16_000_000,
    });
}

function syncReaders() {
    for (const [root, reader] of readers) {
        if (root.isConnected && root.dataset.studyPdfReader === reader.source) continue;

        readers.delete(root);
        reader.listeners.abort();
        reader.resize?.disconnect();
        window.clearTimeout(reader.resizeTimer);
        window.clearTimeout(reader.loadTimer);
        window.clearTimeout(reader.renderTimer);
        reader.renderTask?.cancel();
        dispose(reader);
    }

    for (const root of document.querySelectorAll(readerSelector)) {
        if (!readers.has(root)) mountReader(root);
    }
}

function mountReader(root) {
    const child = suffix => root.querySelector('[data-study-pdf-reader-' + suffix + ']');
    const reader = {
        source: root.dataset.studyPdfReader,
        root,
        viewport: child('viewport') ?? root,
        canvas: child('canvas'),
        status: child('status'),
        prev: child('prev'),
        next: child('next'),
        zoomOut: child('zoom-out'),
        zoomIn: child('zoom-in'),
        listeners: new AbortController(),
        number: 1,
        zoom: 1,
        busy: true,
    };
    if (!reader.canvas || !reader.status) return;
    readers.set(root, reader);

    const update = (number, zoom) => {
        if (!reader.document || reader.busy || !mounted(reader)) return;
        reader.number = number;
        reader.zoom = zoom;
        drawPage(reader);
    };
    const listen = (button, handler) => button?.addEventListener('click', handler, { signal: reader.listeners.signal });
    listen(reader.prev, () => update(Math.max(1, reader.number - 1), reader.zoom));
    listen(reader.next, () => update(Math.min(reader.document.numPages, reader.number + 1), reader.zoom));
    listen(reader.zoomOut, () => update(reader.number, Math.max(.75, reader.zoom - .25)));
    listen(reader.zoomIn, () => update(reader.number, Math.min(2.5, reader.zoom + .25)));
    reader.resize = new ResizeObserver(() => {
        const width = reader.viewport.clientWidth;
        if (!width || reader.width === width) return;
        reader.width = width;
        window.clearTimeout(reader.resizeTimer);
        reader.resizeTimer = window.setTimeout(() => {
            if (!reader.document || !mounted(reader)) return;
            if (reader.busy) reader.redraw = true;
            else drawPage(reader);
        }, 100);
    });
    reader.resize.observe(reader.viewport);
    reader.status.textContent = 'Loading PDF…';
    updateControls(reader);
    openReader(reader);
}

function mounted(reader) {
    return reader.root.isConnected && readers.get(reader.root) === reader;
}

function updateControls(reader) {
    const disabled = reader.busy || !reader.document;
    if (reader.prev) reader.prev.disabled = disabled || reader.number <= 1;
    if (reader.next) reader.next.disabled = disabled || reader.number >= reader.document?.numPages;
    if (reader.zoomOut) reader.zoomOut.disabled = disabled || reader.zoom <= .75;
    if (reader.zoomIn) reader.zoomIn.disabled = disabled || reader.zoom >= 2.5;
}

async function openReader(reader) {
    try {
        const url = new URL(reader.source, window.location.href);
        if (url.origin !== window.location.origin) throw new Error('PDF must be available on this site.');

        const pdf = await engine();
        if (!mounted(reader)) return;

        reader.pdf = pdf;
        reader.loading = loadPdf(pdf, url);
        reader.loadTimer = window.setTimeout(() => dispose(reader), 20_000);
        reader.document = await reader.loading.promise;
        window.clearTimeout(reader.loadTimer);
        if (mounted(reader)) await drawPage(reader);
    } catch {
        if (mounted(reader)) {
            reader.status.textContent = 'Could not open this PDF. Try downloading it instead.';
            reader.busy = false;
            updateControls(reader);
        }
        await dispose(reader);
    } finally {
        window.clearTimeout(reader.loadTimer);
    }
}

async function drawPage(reader) {
    if (!mounted(reader)) return;
    const { canvas, document, pdf, viewport, number, zoom } = reader;
    const label = 'Page ' + number + ' of ' + document.numPages;
    reader.busy = true;
    reader.status.textContent = 'Loading ' + label.toLowerCase() + '…';
    updateControls(reader);
    let page;

    try {
        reader.renderTimer = window.setTimeout(() => {
            reader.renderTask?.cancel();
            dispose(reader);
        }, 15_000);
        page = await document.getPage(number);
        if (!mounted(reader)) return;

        const natural = page.getViewport({ scale: 1 });
        const { paddingLeft, paddingRight } = window.getComputedStyle(viewport);
        const sidePadding = (Number.parseFloat(paddingLeft) || 0) + (Number.parseFloat(paddingRight) || 0);
        const cssWidth = Math.min(1040, Math.max(1, viewport.clientWidth - sidePadding - 2)) * zoom;
        const cssScale = cssWidth / natural.width;
        const cssHeight = natural.height * cssScale;
        if (!Number.isFinite(cssWidth + cssHeight) || cssHeight <= 0) throw new Error('Invalid PDF page size.');

        const pixels = Math.min(window.devicePixelRatio || 1, 2, 2900 / Math.max(cssWidth, cssHeight), Math.sqrt(5_000_000 / (cssWidth * cssHeight)));
        const raster = page.getViewport({ scale: cssScale * pixels });
        canvas.width = Math.max(1, Math.ceil(raster.width));
        canvas.height = Math.max(1, Math.ceil(raster.height));
        canvas.style.width = Math.round(cssWidth) + 'px';
        canvas.style.height = Math.round(cssHeight) + 'px';
        canvas.hidden = true;
        reader.renderTask = page.render({
            canvas,
            viewport: raster,
            annotationMode: pdf.AnnotationMode.DISABLE,
            background: '#ffffff',
        });
        await reader.renderTask.promise;
        if (!mounted(reader)) return;

        canvas.hidden = false;
        reader.status.textContent = label;
    } catch {
        if (mounted(reader)) {
            canvas.hidden = true;
            reader.status.textContent = 'Could not display ' + label.toLowerCase() + '. Try downloading the PDF instead.';
            if (reader.disposal) reader.document = null;
        }
    } finally {
        window.clearTimeout(reader.renderTimer);
        reader.renderTask = null;
        page?.cleanup();
        if (mounted(reader)) {
            reader.busy = false;
            updateControls(reader);
            if (reader.redraw && reader.document) {
                reader.redraw = false;
                drawPage(reader);
            }
        }
    }
}

function schedule() {
    if (scheduled) return;
    scheduled = true;
    requestAnimationFrame(sync);
}

new MutationObserver(schedule).observe(document.documentElement, {
    childList: true,
    subtree: true,
    attributes: true,
    attributeFilter: ['data-study-pdf-preview', 'data-study-pdf-reader'],
});
document.addEventListener('livewire:navigated', schedule);
schedule();
