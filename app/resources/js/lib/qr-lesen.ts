// Reads the Swiss QR code from a photo or PDF in the browser, so no file leaves the device for it
// and it works on any hosting. pdf.js loads only when a PDF is chosen.

async function ausBild(datei: File): Promise<ImageData[]> {
    const bild = await createImageBitmap(datei);
    // Phone photos are large; 2000 px on the long side keeps the code readable and the decoder fast.
    const faktor = Math.min(1, 2000 / Math.max(bild.width, bild.height));
    return [zeichne(bild, faktor)];
}

function zeichne(quelle: CanvasImageSource & { width: number; height: number }, faktor: number): ImageData {
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(quelle.width * faktor);
    canvas.height = Math.round(quelle.height * faktor);
    const ctx = canvas.getContext('2d', { willReadFrequently: true })!;
    ctx.drawImage(quelle, 0, 0, canvas.width, canvas.height);
    return ctx.getImageData(0, 0, canvas.width, canvas.height);
}

async function ausPdf(datei: File): Promise<ImageData[]> {
    const pdfjs = await import('pdfjs-dist');
    const worker = await import('pdfjs-dist/build/pdf.worker.min.mjs?url');
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default;
    const pdf = await pdfjs.getDocument({ data: await datei.arrayBuffer() }).promise;
    const seiten: ImageData[] = [];
    // The payment part sits at the bottom of the first or last page.
    for (const nr of [...new Set([pdf.numPages, 1])]) {
        const seite = await pdf.getPage(nr);
        const ansicht = seite.getViewport({ scale: 3 });
        const canvas = document.createElement('canvas');
        canvas.width = ansicht.width;
        canvas.height = ansicht.height;
        await seite.render({ canvas, viewport: ansicht }).promise;
        seiten.push(canvas.getContext('2d')!.getImageData(0, 0, canvas.width, canvas.height));
    }
    return seiten;
}

export async function qrLesen(datei: File): Promise<string | null> {
    const { default: jsQR } = await import('jsqr');
    const bilder = datei.type === 'application/pdf' ? await ausPdf(datei) : await ausBild(datei);
    for (const b of bilder) {
        const code = jsQR(b.data, b.width, b.height, { inversionAttempts: 'dontInvert' });
        if (code?.data.startsWith('SPC')) return code.data;
    }
    return null;
}
