import { httpResource } from '@angular/common/http';
import { DatePipe, DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ThemeService, UiButton, UiSelect, UiSwitch, UiTextField } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { CardLang } from '../../core/models';
import { Notifier } from '../../core/notifier';

@Component({
  selector: 'app-account',
  imports: [ReactiveFormsModule, RouterLink, UiButton, UiSelect, UiSwitch, UiTextField, DatePipe, DecimalPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page narrow">
      <header class="page-head">
        <div><h1>Compte</h1><p class="muted">{{ auth.currentUser()?.email }}</p></div>
        <div class="row">
          @if (auth.isAdmin()) { <a uiButton variant="outline" icon="shield-check" routerLink="/admin">Gérer les membres</a> }
          <button type="button" uiButton variant="outline" icon="log-out" (click)="logout()">Se déconnecter</button>
        </div>
      </header>
      <form class="panel stack" [formGroup]="profile" (ngSubmit)="saveProfile()">
        <h2>Profil</h2>
        <ui-text-field label="Nom affiché aux membres" formControlName="displayName" [maxLength]="40" />
        <ui-select label="Langue des cartes" hint="Si une carte n’existe pas en français, la version anglaise s’affiche." [options]="langs" formControlName="cardLang" />
        <ui-switch formControlName="collectionShared" description="Les autres membres la voient en lecture seule. Vos rangements restent privés.">Partager ma collection</ui-switch>
        <div><button type="submit" uiButton>Enregistrer</button></div>
      </form>
      <section class="panel stack">
        <h2>Apparence</h2>
        <ui-select label="Thème" [options]="themes" [value]="theme.preference()" (selectionChange)="theme.setTheme($event?.value ?? 'system')" />
      </section>
      <form class="panel stack" [formGroup]="password" (ngSubmit)="savePassword()">
        <h2>Mot de passe</h2>
        <ui-text-field label="Mot de passe actuel" type="password" autocomplete="current-password" formControlName="current" />
        <ui-text-field label="Nouveau mot de passe" type="password" autocomplete="new-password" hint="12 caractères au minimum." formControlName="next" />
        <div><button type="submit" uiButton icon="key-round" [loading]="pending()">Changer le mot de passe</button></div>
      </form>
      @if (status.hasValue()) {
        <p class="small muted num">
          Catalogue : {{ status.value().prints | number }} impressions{{ status.value().updatedAt ? ', prix du ' : '' }}{{ status.value().updatedAt | date: 'longDate' }}. {{ status.value().scannable | number }} reconnues par le scan.
        </p>
      }
    </div>
  `,
  styles: `.narrow { max-width: 42rem; }`,
})
export class AccountPage {
  protected readonly auth = inject(AuthService);
  protected readonly theme = inject(ThemeService);
  private readonly notifier = inject(Notifier);
  private readonly fb = inject(FormBuilder).nonNullable;

  protected readonly langs: { value: CardLang; label: string }[] = [
    { value: 'fr', label: 'Français' },
    { value: 'en', label: 'Anglais' },
  ];
  protected readonly themes = [
    { value: 'system', label: 'Comme l’appareil' },
    { value: 'light', label: 'Clair' },
    { value: 'dark', label: 'Sombre' },
  ];
  protected readonly pending = signal(false);
  protected readonly status = httpResource<{ updatedAt: string | null; prints: number; scannable: number }>(() => '/api/catalog/status');

  protected readonly profile = this.fb.group({
    displayName: [this.auth.currentUser()?.displayName ?? '', [Validators.required, Validators.minLength(2)]],
    cardLang: [this.auth.cardLang()],
    collectionShared: [this.auth.currentUser()?.collectionShared ?? false],
  });
  protected readonly password = this.fb.group({ current: ['', Validators.required], next: ['', [Validators.required, Validators.minLength(12)]] });

  protected saveProfile(): void {
    if (this.profile.invalid) return;
    this.auth.updateProfile(this.profile.getRawValue()).subscribe({ next: () => this.notifier.success('Profil enregistré.'), error: (e: unknown) => this.notifier.error(e) });
  }

  protected savePassword(): void {
    this.password.markAllAsTouched();
    if (this.password.invalid) return;
    const { current, next } = this.password.getRawValue();
    this.pending.set(true);
    this.auth.updatePassword(current, next).subscribe({
      next: () => {
        this.pending.set(false);
        this.password.reset();
        this.notifier.success('Mot de passe changé.');
      },
      error: (e: unknown) => {
        this.pending.set(false);
        this.notifier.error(e);
      },
    });
  }

  /** Rechargement complet : aucune donnée du membre ne reste en mémoire pour le suivant. */
  protected logout(): void {
    this.auth.logout().subscribe({ next: () => location.assign(document.baseURI), error: (e: unknown) => this.notifier.error(e) });
  }
}
