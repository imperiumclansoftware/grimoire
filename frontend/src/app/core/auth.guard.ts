import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { map, of, switchMap } from 'rxjs';
import { AuthService } from './auth.service';

/**
 * Guards d'ERGONOMIE uniquement : ils évitent d'afficher un écran inutilisable.
 * Ils ne protègent rien — chaque endpoint est protégé côté Symfony (access_control + Voters).
 */
export const authGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  const router = inject(Router);

  if (auth.isAuthenticated()) {
    return true;
  }
  return auth.refresh().pipe(
    switchMap((user) => (user ? of(true) : auth.setupPending().pipe(map((pending) => router.createUrlTree([pending ? '/installation' : '/login']))))),
  );
};

/** Installation : accessible seulement tant qu'aucun compte n'existe (ensuite, l'accueil décide) ; connexion : seulement ensuite. */
export const setupGuard =
  (installing: boolean): CanActivateFn =>
  () => {
    const router = inject(Router);
    return inject(AuthService)
      .setupPending()
      .pipe(map((pending) => (pending === installing ? true : router.createUrlTree([pending ? '/installation' : '/']))));
  };
