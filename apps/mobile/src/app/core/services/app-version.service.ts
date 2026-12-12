import { DOCUMENT } from '@angular/common';
import { Injectable, inject } from '@angular/core';
import { NavigationEnd, Router } from '@angular/router';
import { filter } from 'rxjs';

const RELOAD_COOLDOWN_MS = 15_000;
const CHECK_THROTTLE_MS = 30_000;
const RELOAD_STORAGE_KEY = 'symbolon_last_auto_reload_at';
const SCRIPT_SRC_REGEX = /<script\b[^>]*\bsrc=["']([^"']+)["'][^>]*>/gi;

export function extractScriptSignature(html: string): string {
  const sources: string[] = [];
  let match = SCRIPT_SRC_REGEX.exec(html);

  while (match !== null) {
    const src = match[1]?.trim();
    if (src) {
      sources.push(src);
    }
    match = SCRIPT_SRC_REGEX.exec(html);
  }

  SCRIPT_SRC_REGEX.lastIndex = 0;
  return sources.sort().join('|');
}

export function isStaleChunkError(error: unknown): boolean {
  const message =
    error instanceof Error
      ? error.message
      : typeof error === 'string'
        ? error
        : typeof error === 'object' && error !== null && 'message' in error
          ? String((error as { readonly message?: unknown }).message ?? '')
          : '';

  return (
    message.includes('ChunkLoadError') ||
    message.includes('Loading chunk') ||
    message.includes('Failed to fetch dynamically imported module') ||
    message.includes('Importing a module script failed')
  );
}

@Injectable({ providedIn: 'root' })
export class AppVersionService {
  private readonly _doc = inject(DOCUMENT);
  private readonly _router = inject(Router);

  private _initialized = false;
  private _baselineSignature: string | null = null;
  private _baselineMainEtag: string | null = null;
  private _lastCheckedAt = 0;

  public startMonitoring(): void {
    if (this._initialized || typeof window === 'undefined' || typeof fetch !== 'function') {
      return;
    }

    this._initialized = true;
    this._baselineSignature = this.readCurrentDomScriptSignature();

    void this.captureBaselineMainEtag();

    this._doc.addEventListener('visibilitychange', () => {
      if (this._doc.visibilityState === 'visible') {
        void this.checkForUpdate(true);
      }
    });

    this._router.events
      .pipe(filter((event): event is NavigationEnd => event instanceof NavigationEnd))
      .subscribe(() => {
        void this.checkForUpdate(false);
      });
  }

  public async checkForUpdate(force: boolean): Promise<boolean> {
    if (typeof window === 'undefined' || typeof fetch !== 'function') {
      return false;
    }

    const now = Date.now();
    if (!force && now - this._lastCheckedAt < CHECK_THROTTLE_MS) {
      return false;
    }
    this._lastCheckedAt = now;

    try {
      const response = await fetch(`/index.html?_v=${now}`, {
        cache: 'no-store',
        headers: { 'Cache-Control': 'no-cache' },
      });

      if (!response.ok) {
        return false;
      }

      const html = await response.text();
      const latestSignature = extractScriptSignature(html);

      if (
        this._baselineSignature !== null &&
        latestSignature.length > 0 &&
        latestSignature !== this._baselineSignature
      ) {
        this.reloadOnceForUpdate();
        return true;
      }

      // In local dev (`ng serve`), script names stay unhashed (`main.js`), so compare main.js ETag/Last-Modified.
      const mainSrc = this.findUnhashedMainScript(latestSignature);
      if (mainSrc !== null) {
        const latestEtag = await this.fetchAssetTag(mainSrc);
        if (
          this._baselineMainEtag !== null &&
          latestEtag !== null &&
          latestEtag !== this._baselineMainEtag
        ) {
          this.reloadOnceForUpdate();
          return true;
        }
      }
    } catch {
      // Ignore transient offline/network errors silently.
    }

    return false;
  }

  public reloadOnceForUpdate(): void {
    if (typeof window === 'undefined') {
      return;
    }

    try {
      const lastReloadRaw = window.sessionStorage.getItem(RELOAD_STORAGE_KEY);
      const lastReload = lastReloadRaw !== null ? Number(lastReloadRaw) : 0;
      const now = Date.now();

      if (Number.isFinite(lastReload) && now - lastReload < RELOAD_COOLDOWN_MS) {
        return;
      }

      window.sessionStorage.setItem(RELOAD_STORAGE_KEY, String(now));
    } catch {
      // Proceed even if sessionStorage is unavailable.
    }

    window.location.reload();
  }

  private readCurrentDomScriptSignature(): string {
    const scripts = Array.from(this._doc.querySelectorAll('script[src]'))
      .map((el) => el.getAttribute('src')?.trim() ?? '')
      .filter((src) => src.length > 0)
      .sort();

    return scripts.join('|');
  }

  private findUnhashedMainScript(signature: string): string | null {
    const match = signature
      .split('|')
      .find((src) => src === 'main.js' || src === '/main.js' || src.endsWith('/main.js'));
    return match ?? null;
  }

  private async captureBaselineMainEtag(): Promise<void> {
    if (this._baselineSignature === null) {
      return;
    }

    const mainSrc = this.findUnhashedMainScript(this._baselineSignature);
    if (mainSrc !== null) {
      this._baselineMainEtag = await this.fetchAssetTag(mainSrc);
    }
  }

  private async fetchAssetTag(src: string): Promise<string | null> {
    try {
      const url = src.startsWith('/') ? src : `/${src}`;
      const res = await fetch(`${url}?_v=${Date.now()}`, {
        method: 'HEAD',
        cache: 'no-store',
      });

      if (!res.ok) {
        return null;
      }

      return res.headers.get('etag') ?? res.headers.get('last-modified') ?? res.headers.get('content-length');
    } catch {
      return null;
    }
  }
}
