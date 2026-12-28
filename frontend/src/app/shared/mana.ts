import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';

/** Coût ou texte contenant des symboles « {2}{W/U} ». Les symboles ont un équivalent textuel. */
@Component({
  selector: 'app-mana',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `@for (part of parts(); track $index) {@if (part.icon) {<i [class]="'ms ms-cost ms-' + part.icon" role="img" [attr.aria-label]="part.text"></i>} @else {{{ part.text }}}}`,
  styles: `:host { white-space: pre-line; } i { font-size: 0.82em; margin: 0 1px; vertical-align: baseline; }`,
})
export class Mana {
  readonly text = input.required<string>();

  protected readonly parts = computed(() =>
    this.text()
      .split(/(\{[^}]+\})/)
      .filter((p) => p !== '')
      .map((p) => ({ text: p, icon: p.startsWith('{') ? symbolClass(p) : null })),
  );
}

export function symbolClass(symbol: string): string {
  const code = symbol.slice(1, -1).replaceAll('/', '').toLowerCase();
  return { t: 'tap', q: 'untap', '½': '1-2', '∞': 'infinity' }[code] ?? code;
}
