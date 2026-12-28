import { ChangeDetectionStrategy, Component, booleanAttribute, computed, inject, input, signal } from '@angular/core';
import { AuthService } from '../core/auth.service';
import { CardPrint } from '../core/models';

/** Image d'une carte dans la langue préférée, avec repli sur l'anglais puis sur le nom. */
@Component({
  selector: 'app-card-image',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (src(); as url) {
      <img [src]="url" [alt]="alt()" [attr.loading]="eager() ? 'eager' : 'lazy'" decoding="async" width="63" height="88" (error)="fail(url)" />
    } @else {
      <span class="missing">{{ alt() }}</span>
    }
    @if (foil()) {
      <span class="foil" aria-hidden="true"></span>
    }
  `,
  styles: `
    :host {
      position: relative;
      display: block;
      aspect-ratio: var(--app-card-ratio);
      overflow: hidden;
      border-radius: 4.75% / 3.4%;
      background: var(--ui-color-surface-raised);
      box-shadow: var(--ui-shadow-sm);
    }
    img { display: block; width: 100%; height: 100%; object-fit: cover; }
    .missing {
      display: grid;
      place-items: center;
      height: 100%;
      padding: var(--ui-space-2);
      text-align: center;
      font-size: var(--ui-font-size-sm);
      color: var(--ui-color-text-muted);
      border: 1px dashed var(--ui-color-border-strong);
      border-radius: inherit;
    }
    .foil {
      position: absolute;
      inset: 0;
      pointer-events: none;
      mix-blend-mode: color-dodge;
      opacity: 0.28;
      background: linear-gradient(115deg, transparent 20%, #f0a 35%, #fd0 45%, #0fa 55%, #08f 65%, transparent 80%);
    }
  `,
})
export class CardImage {
  readonly print = input.required<CardPrint>();
  readonly alt = input.required<string>();
  readonly back = input(false, { transform: booleanAttribute });
  readonly large = input(false, { transform: booleanAttribute });
  readonly foil = input(false, { transform: booleanAttribute });
  readonly eager = input(false, { transform: booleanAttribute });
  /** Langue imposée (lot possédé) ; sinon la préférence du membre. */
  readonly lang = input<string>();

  private readonly auth = inject(AuthService);
  protected readonly failed = signal<readonly string[]>([]);

  protected readonly src = computed(() => {
    const p = this.print();
    const french = (this.lang() ?? this.auth.cardLang()) === 'fr';
    const choices = this.back() ? [french ? p.frImageBack : null, p.imageBack] : [french ? p.frImage : null, p.image];
    const urls = choices.filter((u): u is string => u !== null).map((u) => (this.large() ? u.replace('/grid/', '/display/') : u));
    return urls.find((u) => !this.failed().includes(u)) ?? null;
  });

  protected fail(url: string): void {
    this.failed.update((urls) => [...urls, url]);
  }
}
