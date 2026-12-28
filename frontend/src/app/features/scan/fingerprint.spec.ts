import { BOXES, fingerprints } from './fingerprint';

/** Calculée par backend/src/Scan/Fingerprint.php sur la même image (backend/tests/Unit/FingerprintTest.php). */
const REFERENCE = '936463c33c9c2e9907d16d6b4c198d59e237b80e8562b90e6a35cff15dc86d6ad3607c9726ba09dd4ebb4dfb3144b622d805d360d344da05b62231444fbb4ffb';

const W = 252;
const H = 352;

function mosaic(light = 0): Uint8ClampedArray {
  const pixels = new Uint8ClampedArray(W * H * 4);
  for (let y = 0; y < H; y++)
    for (let x = 0; x < W; x++) {
      const [cx, cy] = [Math.floor(x / 28), Math.floor(y / 32)];
      const v = 20 + ((cx * 37 + cy * 91 + cx * cy * 53) % 180) + light;
      pixels.set([v, v, v, 255], 4 * (y * W + x));
    }
  return pixels;
}

function distance(a: string, b: string): number {
  let bits = 0;
  for (let i = 0; i < a.length; i++) bits += (parseInt(a[i], 16) ^ parseInt(b[i], 16)).toString(2).replaceAll('0', '').length;
  return bits;
}

describe('fingerprints', () => {
  it('donne la même empreinte que le serveur', () => {
    const [hash] = fingerprints(mosaic(), W, H);
    expect(hash).toMatch(/^[0-9a-f]{128}$/);
    // Le serveur réduit l'image avec GD, qui arrondit au pixel : quelques bits diffèrent toujours.
    expect(distance(hash, REFERENCE)).toBeLessThan(40);
  });

  it('ne dépend pas de la luminosité', () => {
    expect(distance(fingerprints(mosaic(), W, H)[0], fingerprints(mosaic(30), W, H)[0])).toBeLessThan(4);
  });

  it('essaie 27 cadrages, les 3 centrés en premier', () => {
    expect(BOXES.length).toBe(27);
    for (const box of BOXES.slice(0, 3)) expect(box.x * 2 + box.w).toBeCloseTo(1);
  });
});
