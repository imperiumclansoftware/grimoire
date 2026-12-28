import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Observable, catchError, map, of, switchMap, tap } from 'rxjs';
import { CardLang } from './models';

export interface Profile {
  readonly displayName: string;
  readonly collectionShared: boolean;
  readonly cardLang: CardLang;
}

export interface CurrentUser extends Profile {
  readonly id: string; // UUID opaque : ni généré ni interprété côté client
  readonly email: string;
  readonly roles: readonly string[];
}

/**
 * État d'authentification en mémoire uniquement (signal).
 * Jamais de jeton ni de donnée personnelle dans localStorage / sessionStorage.
 */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly user = signal<CurrentUser | null>(null);

  readonly currentUser = this.user.asReadonly();
  readonly isAuthenticated = computed(() => this.user() !== null);
  readonly cardLang = computed<CardLang>(() => this.user()?.cardLang ?? 'fr');
  /** Affichage du menu seulement : l'API vérifie le rôle. */
  readonly isAdmin = computed(() => this.user()?.roles.includes('ROLE_ADMIN') ?? false);

  /** Recharge la session existante (cookie HttpOnly) au démarrage ou après un rafraîchissement. */
  refresh(): Observable<CurrentUser | null> {
    return this.http.get<CurrentUser>('/api/me').pipe(
      catchError(() => of(null)),
      tap((user) => this.user.set(user)),
    );
  }

  /** Vrai tant qu'aucun compte n'existe : l'interface propose alors l'installation. */
  setupPending(): Observable<boolean> {
    return this.http.get<{ pending: boolean }>('/api/setup').pipe(
      map((state) => state.pending),
      catchError(() => of(false)),
    );
  }

  /** Crée le premier administrateur ; la session est ouverte par l'API. */
  setup(input: { code: string; email: string; displayName: string; password: string }): Observable<CurrentUser | null> {
    return this.http.post<unknown>('/api/setup', { ...input, email: input.email.trim().toLowerCase() }).pipe(switchMap(() => this.refresh()));
  }

  login(email: string, password: string): Observable<CurrentUser> {
    return this.http.post<CurrentUser>('/api/login', { email: email.trim().toLowerCase(), password }).pipe(tap((user) => this.user.set(user)));
  }

  updateProfile(profile: Profile): Observable<CurrentUser> {
    return this.http.put<CurrentUser>('/api/me', profile).pipe(tap((user) => this.user.set(user)));
  }

  updatePassword(current: string, next: string): Observable<void> {
    return this.http.put<undefined>('/api/me/password', { current, new: next });
  }

  logout(): Observable<void> {
    return this.http.post<null>('/api/logout', null).pipe(
      map(() => undefined),
      tap(() => this.user.set(null)),
    );
  }
}
