import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { UiIcon, UiIconButton } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { Notifier } from '../../core/notifier';

interface NavItem {
  readonly path: string;
  readonly label: string;
  readonly icon: string;
  readonly exact?: boolean;
  /** Présent dans la barre du bas sur mobile. */
  readonly mobile?: boolean;
}

/** Barre latérale sur grand écran, barre du bas sur mobile : mêmes liens, une seule liste. */
@Component({
  selector: 'app-shell',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, UiIcon, UiIconButton],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <a class="skip" href="#contenu" (click)="skip($event, main)">Aller au contenu</a>
    <nav aria-label="Navigation principale">
      <a class="brand" routerLink="/"><img src="icons/icon.svg" alt="" width="36" height="36" />Grimoire</a>
      @for (item of items(); track item.path) {
        <a class="link" [class.desktop]="!item.mobile" [class.scan]="item.path === '/scan'" [routerLink]="item.path" routerLinkActive="active" ariaCurrentWhenActive="page" [routerLinkActiveOptions]="{ exact: item.exact ?? false }">
          <ui-icon [name]="item.icon" size="1.35rem" /><span>{{ item.label }}</span>
        </a>
      }
    </nav>
    <header class="mobile-bar">
      <a class="brand" routerLink="/"><img src="icons/icon.svg" alt="" width="28" height="28" />Grimoire</a>
      <a uiIconButton icon="users" label="Membres" routerLink="/membres"></a>
      <a uiIconButton icon="user" label="Compte" routerLink="/compte"></a>
    </header>
    <main id="contenu" #main tabindex="-1">
      <router-outlet />
      <footer class="muted">
        Grimoire est un contenu de fan non officiel, autorisé par la Politique des contenus de fans. Non approuvé ni sponsorisé par Wizards. Certaines parties des matériaux utilisés sont la propriété de Wizards of the Coast.
        ©Wizards of the Coast LLC. Données et images : Scryfall.
      </footer>
    </main>
    <div class="notice" role="status" aria-live="polite">
      @if (notifier.notice(); as notice) {
        <p [class]="notice.tone">
          <ui-icon [name]="notice.tone === 'success' ? 'check' : 'triangle-alert'" />{{ notice.text }}
          <button type="button" uiIconButton icon="x" size="sm" label="Fermer le message" [tooltip]="false" (click)="notifier.clear()"></button>
        </p>
      }
    </div>
  `,
  styleUrl: './shell.scss',
})
export class Shell {
  private readonly auth = inject(AuthService);
  protected readonly notifier = inject(Notifier);

  protected readonly items = computed<NavItem[]>(() => [
    { path: '/', label: 'Accueil', icon: 'house', exact: true, mobile: true },
    { path: '/cartes', label: 'Cartes', icon: 'search', mobile: true },
    { path: '/scan', label: 'Scanner', icon: 'scan-line', mobile: true },
    { path: '/collection', label: 'Collection', icon: 'library', mobile: true },
    { path: '/decks', label: 'Decks', icon: 'layers', mobile: true },
    { path: '/membres', label: 'Membres', icon: 'users' },
    { path: '/compte', label: 'Compte', icon: 'user' },
    ...(this.auth.isAdmin() ? [{ path: '/admin', label: 'Administration', icon: 'shield-check' }] : []),
  ]);

  /** Un lien d'ancre suivrait <base href> et quitterait la page : on déplace le focus nous-mêmes. */
  protected skip(event: Event, main: HTMLElement): void {
    event.preventDefault();
    main.focus();
  }
}
