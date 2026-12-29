/** Characters every phone can show in a plain (GSM-7) SMS. Anything else, Bangla included, makes the SMS Unicode. */
const GSM = /^[A-Za-z0-9 \r\n@£$¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ!"#¤%&'()*+,\-./:;<=>?¡ÄÖÑÜ§¿äöñüà^{}\\[~\]|€]*$/

/**
 * How many SMS a text is billed as. A plain text fits 160 characters in one SMS and 153 in each part of a
 * longer one; a Unicode text (Bangla) fits 70, then 67 per part.
 */
export function smsParts(text: string): { length: number, parts: number, unicode: boolean } {
  const length = text.length
  const unicode = !GSM.test(text)
  const [single, multi] = unicode ? [70, 67] : [160, 153]
  return { length, parts: length === 0 ? 0 : length <= single ? 1 : Math.ceil(length / multi), unicode }
}
