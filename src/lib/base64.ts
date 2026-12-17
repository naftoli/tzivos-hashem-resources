/** Decode a base64 payload into bytes. Throws when the payload is missing or not base64. */
export function bytesFromBase64(b64: string | undefined): Uint8Array {
  const bin = atob(b64 as string);
  const bytes = new Uint8Array(bin.length);
  for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
  return bytes;
}
