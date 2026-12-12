import { extractScriptSignature, isStaleChunkError } from './app-version.service';

describe('app-version.service helpers', () => {
  it('extracts a stable sorted script signature from index.html', () => {
    const oldHtml = `
      <html><body>
        <script src="polyfills-AAA.js" type="module"></script>
        <script src="main-111.js" type="module"></script>
      </body></html>
    `;
    const newHtml = `
      <html><body>
        <script src="main-222.js" type="module"></script>
        <script src="polyfills-AAA.js" type="module"></script>
      </body></html>
    `;

    expect(extractScriptSignature(oldHtml)).toBe('main-111.js|polyfills-AAA.js');
    expect(extractScriptSignature(newHtml)).toBe('main-222.js|polyfills-AAA.js');
    expect(extractScriptSignature(oldHtml)).not.toBe(extractScriptSignature(newHtml));
  });

  it('detects dynamic chunk load failures across browsers', () => {
    expect(
      isStaleChunkError(new Error('Failed to fetch dynamically imported module: /chunk-XYZ.js'))
    ).toBeTrue();
    expect(isStaleChunkError(new Error('ChunkLoadError: Loading chunk 42 failed.'))).toBeTrue();
    expect(isStaleChunkError(new Error('Normal validation error'))).toBeFalse();
  });
});
