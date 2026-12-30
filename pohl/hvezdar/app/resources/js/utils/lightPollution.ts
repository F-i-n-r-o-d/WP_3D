/**
 * Odhadne Bortleovu stupnici (2–9) přímo z jasu pixelu satelitní dlaždice NASA GIBS (Zoom 8).
 */
export async function estimateBortleFromNasaTile(lat: number, lng: number): Promise<number | null> {
    try {
        const zoom = 8;
        const n = Math.pow(2, zoom);

        // Převod GPS na Web Mercator souřadnice dlaždice a přesný pixel (0–255)
        const xFloat = ((lng + 180) / 360) * n;
        const latRad = (lat * Math.PI) / 180;
        const yFloat = ((1 - Math.log(Math.tan(latRad) + 1 / Math.cos(latRad)) / Math.PI) / 2) * n;

        const tileX = Math.floor(xFloat);
        const tileY = Math.floor(yFloat);
        const pixelX = Math.min(255, Math.max(0, Math.floor((xFloat - tileX) * 256)));
        const pixelY = Math.min(255, Math.max(0, Math.floor((yFloat - tileY) * 256)));

        const tileUrl = `https://map1.vis.earthdata.nasa.gov/wmts-webmerc/VIIRS_CityLights_2012/default//GoogleMapsCompatible_Level8/${zoom}/${tileY}/${tileX}.jpg`;

        const img = await new Promise<HTMLImageElement>((resolve, reject) => {
            const image = new Image();
            image.crossOrigin = 'Anonymous';
            const timer = setTimeout(() => reject(new Error('Timeout')), 4000);

            image.onload = () => {
                clearTimeout(timer);
                resolve(image);
            };
            image.onerror = () => {
                clearTimeout(timer);
                reject(new Error('Failed to load NASA tile'));
            };
            image.src = tileUrl;
        });

        const canvas = document.createElement('canvas');
        canvas.width = 256;
        canvas.height = 256;
        const ctx = canvas.getContext('2d');
        if (!ctx) return null;

        ctx.drawImage(img, 0, 0);

        // Průměrujeme 3x3 pixely kolem kliknutí pro stabilnější odhad
        const startX = Math.max(0, pixelX - 1);
        const startY = Math.max(0, pixelY - 1);
        const width = Math.min(3, 256 - startX);
        const height = Math.min(3, 256 - startY);

        const data = ctx.getImageData(startX, startY, width, height).data;
        let totalWarmIntensity = 0;
        const count = width * height;

        for (let i = 0; i < data.length; i += 4) {
            const r = data[i];
            const g = data[i + 1];
            // Měříme žlutý/červený kanál (ignorujeme tmavě modrý šum pozadí NASA snímku)
            totalWarmIntensity += (r + g) / 2;
        }

        const avg = totalWarmIntensity / count;

        // Převod světelné intenzity na Bortleovu stupnici
        if (avg < 15) return 2;
        if (avg < 32) return 3;
        if (avg < 60) return 4;
        if (avg < 95) return 5;
        if (avg < 135) return 6;
        if (avg < 175) return 7;
        if (avg < 215) return 8;
        return 9;
    } catch {
        return null;
    }
}