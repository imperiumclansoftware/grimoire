/**
 * Empreinte visuelle d'une carte : même calcul que backend/src/Scan/Fingerprint.php (voir docs/adr/0004).
 * Toute modification se fait des deux côtés et impose de recalculer l'index.
 */
const N = 32;
const K = 16;
/** x, y, largeur, hauteur en fraction de la carte : carte entière, puis illustration. */
const REGIONS = [
  [0.03, 0.025, 0.94, 0.95],
  [0.08, 0.115, 0.84, 0.43],
] as const;
const COSINES = Array.from({ length: K }, (_, k) => Float64Array.from({ length: N }, (_, n) => Math.cos((Math.PI * (2 * n + 1) * k) / (2 * N))));

export interface Box {
  readonly x: number;
  readonly y: number;
  readonly w: number;
  readonly h: number;
}

/** Cadrages essayés autour du guide, en fractions. Les 3 premiers (centrés) servent au tri grossier du serveur. */
export const BOXES: readonly Box[] = (() => {
  const zooms = [1, 0.96, 0.92];
  const shifts = [-0.012, 0, 0.012];
  const centered = zooms.map((z) => ({ x: (1 - z) / 2, y: (1 - z) / 2, w: z, h: z }));
  const shifted = zooms.flatMap((z) => shifts.flatMap((dx) => shifts.filter((dy) => dx !== 0 || dy !== 0).map((dy) => ({ x: (1 - z) / 2 + dx, y: (1 - z) / 2 + dy, w: z, h: z }))));
  return [...centered, ...shifted];
})();

/** Une empreinte hexadécimale (128 caractères) par cadrage, à partir des pixels RGBA de la zone du guide. */
export function fingerprints(pixels: Uint8ClampedArray, width: number, height: number, boxes: readonly Box[] = BOXES): string[] {
  const sums = integral(pixels, width, height);
  return boxes.map((box) =>
    REGIONS.map(([rx, ry, rw, rh]) => {
      const region = { x: (box.x + rx * box.w) * width, y: (box.y + ry * box.h) * height, w: rw * box.w * width, h: rh * box.h * height };
      return toHex(bits(shrink(sums, width, height, region)));
    }).join(''),
  );
}

/** Image intégrale de la luminance : la moyenne d'un rectangle se lit ensuite en 4 accès. */
function integral(pixels: Uint8ClampedArray, width: number, height: number): Float64Array {
  const sums = new Float64Array((width + 1) * (height + 1));
  for (let y = 0; y < height; y++) {
    let row = 0;
    for (let x = 0; x < width; x++) {
      const i = 4 * (y * width + x);
      row += 0.299 * pixels[i] + 0.587 * pixels[i + 1] + 0.114 * pixels[i + 2];
      sums[(y + 1) * (width + 1) + x + 1] = sums[y * (width + 1) + x + 1] + row;
    }
  }
  return sums;
}

/** Luminance moyenne sur 32 × 32 cases, bords fractionnaires compris. */
function shrink(sums: Float64Array, width: number, height: number, region: Box): Float64Array {
  const at = (x: number, y: number): number => {
    const cx = Math.max(0, Math.min(width, x));
    const cy = Math.max(0, Math.min(height, y));
    const x0 = Math.min(width - 1, Math.floor(cx));
    const y0 = Math.min(height - 1, Math.floor(cy));
    const fx = cx - x0;
    const fy = cy - y0;
    const i = y0 * (width + 1) + x0;
    const j = i + width + 1;
    return (sums[i] * (1 - fx) + sums[i + 1] * fx) * (1 - fy) + (sums[j] * (1 - fx) + sums[j + 1] * fx) * fy;
  };
  const out = new Float64Array(N * N);
  const w = region.w / N;
  const h = region.h / N;
  for (let j = 0; j < N; j++) {
    for (let i = 0; i < N; i++) {
      const x = region.x + i * w;
      const y = region.y + j * h;
      out[j * N + i] = (at(x + w, y + h) - at(x, y + h) - at(x + w, y) + at(x, y)) / (w * h);
    }
  }
  return out;
}

/** DCT-II, 16 × 16 basses fréquences, comparées à leur médiane (hors luminosité moyenne). */
function bits(luminance: Float64Array): number[] {
  const rows = new Float64Array(N * K);
  for (let y = 0; y < N; y++) {
    for (let k = 0; k < K; k++) {
      let sum = 0;
      for (let x = 0; x < N; x++) sum += luminance[y * N + x] * COSINES[k][x];
      rows[y * K + k] = sum;
    }
  }
  const coefficients: number[] = [];
  for (let j = 0; j < K; j++) {
    for (let k = 0; k < K; k++) {
      let sum = 0;
      for (let y = 0; y < N; y++) sum += rows[y * K + k] * COSINES[j][y];
      coefficients.push(sum);
    }
  }
  const median = coefficients.slice(1).sort((a, b) => a - b)[127];
  return coefficients.map((v) => (v > median ? 1 : 0));
}

function toHex(values: readonly number[]): string {
  let hex = '';
  for (let i = 0; i < values.length; i += 4) hex += ((values[i] << 3) | (values[i + 1] << 2) | (values[i + 2] << 1) | values[i + 3]).toString(16);
  return hex;
}
