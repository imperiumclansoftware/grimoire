import { Routes } from '@angular/router';
import { authGuard, setupGuard } from './core/auth.guard';

export const routes: Routes = [
  { path: 'installation', title: 'Installation · Grimoire', canActivate: [setupGuard(true)], loadComponent: () => import('./features/setup/setup').then((m) => m.Setup) },
  { path: 'login', title: 'Connexion · Grimoire', canActivate: [setupGuard(false)], loadComponent: () => import('./features/login/login').then((m) => m.Login) },
  {
    path: '',
    canActivate: [authGuard],
    loadComponent: () => import('./features/shell/shell').then((m) => m.Shell),
    children: [
      { path: '', pathMatch: 'full', title: 'Accueil · Grimoire', loadComponent: () => import('./features/home/home').then((m) => m.Home) },
      { path: 'cartes', title: 'Cartes · Grimoire', loadComponent: () => import('./features/search/search').then((m) => m.Search) },
      { path: 'cartes/:id', title: 'Carte · Grimoire', loadComponent: () => import('./features/card/card').then((m) => m.Card) },
      { path: 'collection', title: 'Collection · Grimoire', loadComponent: () => import('./features/collection/collection').then((m) => m.Collection) },
      { path: 'decks', title: 'Decks · Grimoire', loadComponent: () => import('./features/decks/decks').then((m) => m.Decks) },
      { path: 'decks/:id', title: 'Deck · Grimoire', loadComponent: () => import('./features/decks/deck').then((m) => m.DeckPage) },
      { path: 'scan', title: 'Scanner · Grimoire', loadComponent: () => import('./features/scan/scan').then((m) => m.Scan) },
      { path: 'membres', title: 'Membres · Grimoire', loadComponent: () => import('./features/members/members').then((m) => m.Members) },
      { path: 'membres/:id', title: 'Collection partagée · Grimoire', loadComponent: () => import('./features/members/member-collection').then((m) => m.MemberCollection) },
      { path: 'compte', title: 'Compte · Grimoire', loadComponent: () => import('./features/account/account').then((m) => m.AccountPage) },
      { path: 'admin', title: 'Comptes des membres · Grimoire', loadComponent: () => import('./features/admin/admin').then((m) => m.Admin) },
    ],
  },
  { path: '**', redirectTo: '' },
];
