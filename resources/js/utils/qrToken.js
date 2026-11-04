const TOKEN_ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

export function generateQrToken() {
    const values = new Uint8Array(16);
    crypto.getRandomValues(values);
    let value = BigInt(`0x${Array.from(values, (byte) => byte.toString(16).padStart(2, '0')).join('')}`);
    let token = '';

    while (value > 0n) {
        token = TOKEN_ALPHABET[Number(value % 62n)] + token;
        value /= 62n;
    }

    return token.padStart(22, '0');
}
