import { createHmac } from 'node:crypto';

/**
 * Génère le code TOTP à 6 chiffres (RFC 6238, SHA1, période 30s) attendu par
 * scheb/2fa-totp pour un secret donné (Base32, celui affiché comme "clé
 * manuelle" dans la modale MFA). Implémenté à la main (crypto natif Node)
 * plutôt qu'avec une dépendance npm dédiée — aucune n'était déjà installée.
 */
function decodeBase32(secret: string): Buffer {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let clean = secret.toUpperCase();
  let end = clean.length;
  while (end > 0 && clean[end - 1] === '=') end--;
  clean = clean.slice(0, end);

  let bits = '';
  for (const char of clean) {
    const index = alphabet.indexOf(char);
    if (index === -1) {
      throw new Error(`Caractère Base32 invalide dans le secret TOTP : "${char}"`);
    }
    bits += index.toString(2).padStart(5, '0');
  }

  const bytes: number[] = [];
  for (let i = 0; i + 8 <= bits.length; i += 8) {
    bytes.push(Number.parseInt(bits.slice(i, i + 8), 2));
  }
  return Buffer.from(bytes);
}

export function totpCode(secret: string, dateEpochSeconds = Math.floor(Date.now() / 1000)): string {
  const period = 30;
  const counter = Math.floor(dateEpochSeconds / period);

  const counterBuffer = Buffer.alloc(8);
  counterBuffer.writeBigUInt64BE(BigInt(counter));

  const key = decodeBase32(secret);
  const hmac = createHmac('sha1', key).update(counterBuffer).digest();

  const offset = hmac.at(-1)! & 0xf;
  const binaryCode =
    ((hmac[offset] & 0x7f) << 24) |
    ((hmac[offset + 1] & 0xff) << 16) |
    ((hmac[offset + 2] & 0xff) << 8) |
    (hmac[offset + 3] & 0xff);

  return String(binaryCode % 1_000_000).padStart(6, '0');
}
