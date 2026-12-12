export interface FilteredTextResult {
  readonly CleanText: string;
  readonly WasFiltered: boolean;
}

const SCRIPT_STYLE_REGEX = /<(script|style)\b[^>]*>[\s\S]*?<\/\1>/gi;
const HTML_TAG_REGEX = /<[^>]*>/g;
const ANGLE_BRACKETS_REGEX = /[<>]/g;
const URL_REGEX =
  /\b(?:https?:\/\/\S+|www\.\S+|[a-z0-9-]+\.(?:com|net|org|io|pt|eu|me|co|app|gg|ly|link)(?:\/\S*)?)/gi;
const EMAIL_REGEX = /[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/gi;
const HANDLE_REGEX = /(^|[\s(])@[a-z0-9._]{2,}/gi;
const PHONE_REGEX = /(?:\+?\d[\s.\-()]*){7,}/g;
const CONTROL_NO_NEWLINE_REGEX = /[\x00-\x1F\x7F]/g;

const ADDRESS_PATTERNS: readonly RegExp[] = [
  /\b(?:rua|avenida|av\.|travessa|tv\.|praceta|alameda|calçada|calcada|estrada|urbaniza[çc][ãa]o)\s+(?:d[aeo]s?\s+)?[a-zÀ-ÿ]{2,}/iu,
  /\b\d{1,5}\s+[a-zÀ-ÿ0-9.'-]{2,30}\s+(?:street|st\.?|avenue|ave\.?|road|rd\.?|boulevard|blvd\.?|lane|ln\.?|drive|dr\.?)\b/iu,
  /\b(?:street|avenue|road|boulevard|lane|drive)\s+[a-zÀ-ÿ0-9.\s'-]{2,35}\b\d{1,5}\b/iu,
  /\b\d{4}-\d{3}\b/,
  /\b(?:zip\s*code|postcode|postal\s*code|c[oó]digo\s*postal|minha\s+morada|morada\s*:|home\s+address|my\s+address)\b/iu,
  /\b(?:apt\.?|apartment|flat|porta|andar)\s*#?\d{1,4}\b/iu,
];

export function filterInterpretationText(raw: string): FilteredTextResult {
  let clean = raw
    .replace(SCRIPT_STYLE_REGEX, ' ')
    .replace(HTML_TAG_REGEX, ' ')
    .replace(ANGLE_BRACKETS_REGEX, '')
    .replace(CONTROL_NO_NEWLINE_REGEX, ' ')
    .replace(EMAIL_REGEX, ' ')
    .replace(URL_REGEX, ' ')
    .replace(HANDLE_REGEX, '$1')
    .replace(PHONE_REGEX, ' ')
    .replace(/\s{2,}/g, ' ')
    .trim();

  if (clean.length > 200) {
    clean = clean.slice(0, 200).trim();
  }

  return {
    CleanText: clean,
    WasFiltered: clean !== raw.trim(),
  };
}

/**
 * Checks whether a chat message contains forbidden off-platform contact details,
 * addresses, links, or markup. Returns a clear user-facing warning when blocked, or null when clean.
 */
export function detectForbiddenChatContent(raw: string): string | null {
  if (/[<>]/.test(raw)) {
    return 'HTML or markup is not allowed in chat. Your message was cleared — please try again with plain text.';
  }

  if (new RegExp(PHONE_REGEX.source).test(raw)) {
    return 'Phone numbers are not allowed in chat. Your message was cleared — please try again without sharing phone numbers.';
  }

  if (ADDRESS_PATTERNS.some((pattern) => pattern.test(raw))) {
    return 'Street or home addresses are not allowed in chat. Your message was cleared — use Find Me below to propose a safe public meeting spot.';
  }

  if (new RegExp(EMAIL_REGEX.source, 'i').test(raw)) {
    return 'Email addresses are not allowed in chat. Your message was cleared — please try again.';
  }

  if (new RegExp(URL_REGEX.source, 'i').test(raw)) {
    return 'Links and website addresses are not allowed in chat. Your message was cleared — please try again.';
  }

  if (new RegExp(HANDLE_REGEX.source, 'i').test(raw)) {
    return 'Social media handles are not allowed in chat. Your message was cleared — please try again.';
  }

  return null;
}
