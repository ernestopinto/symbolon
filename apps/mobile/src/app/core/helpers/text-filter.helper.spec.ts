import { detectForbiddenChatContent, filterInterpretationText } from './text-filter.helper';

describe('text-filter.helper', () => {
  it('auto-filters URLs, emails, handles, phones, and HTML from interpretations', () => {
    const result = filterInterpretationText(
      'Quiet morning light https://example.com clara@example.org @clara_pt +351 912 345 678 <script>alert(1)</script>'
    );

    expect(result.CleanText).toBe('Quiet morning light');
    expect(result.WasFiltered).toBeTrue();
  });

  it('keeps clean plain-text interpretations untouched', () => {
    const result = filterInterpretationText('Feels like patience and travel.');

    expect(result.CleanText).toBe('Feels like patience and travel.');
    expect(result.WasFiltered).toBeFalse();
  });

  it('strips standalone email addresses completely without leaving local-part fragments', () => {
    const result = filterInterpretationText('clara@example.org');

    expect(result.CleanText).toBe('');
    expect(result.WasFiltered).toBeTrue();
  });

  it('blocks phone numbers, street addresses, postal codes, and links in chat', () => {
    expect(detectForbiddenChatContent('here is my number: 917796159, call me please')).not.toBeNull();
    expect(detectForbiddenChatContent('Come to Rua das Flores 42')).not.toBeNull();
    expect(detectForbiddenChatContent('Meet at 221 Baker Street')).not.toBeNull();
    expect(detectForbiddenChatContent('Postal code 4050-253')).not.toBeNull();
    expect(detectForbiddenChatContent('Check https://example.com')).not.toBeNull();
    expect(detectForbiddenChatContent('Propose to Find You then')).toBeNull();
  });
});
