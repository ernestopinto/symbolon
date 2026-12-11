import { Injectable } from '@angular/core';

const TOKEN_STORAGE_KEY = 'symbolon_api_token';

/**
 * Abstracts token persistence so web POC uses sessionStorage (cleared on tab close)
 * and Capacitor native builds can swap in Keychain/Keystore secure storage without touching callers.
 */
@Injectable({ providedIn: 'root' })
export class TokenStorageService {
  private inMemoryToken: string | null = null;

  public getToken(): string | null {
    if (this.inMemoryToken !== null) {
      return this.inMemoryToken;
    }

    try {
      const stored = sessionStorage.getItem(TOKEN_STORAGE_KEY);
      this.inMemoryToken = stored;
      return stored;
    } catch {
      return this.inMemoryToken;
    }
  }

  public setToken(token: string): void {
    this.inMemoryToken = token;

    try {
      sessionStorage.setItem(TOKEN_STORAGE_KEY, token);
    } catch {
      // Fall back to in-memory token if storage is unavailable.
    }
  }

  public clearToken(): void {
    this.inMemoryToken = null;

    try {
      sessionStorage.removeItem(TOKEN_STORAGE_KEY);
    } catch {
      // Ignore storage cleanup errors.
    }
  }
}
