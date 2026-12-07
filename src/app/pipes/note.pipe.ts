import { Pipe, PipeTransform } from '@angular/core';

/**
 * Pipe « note » — formatage unifié des notes CP2i.
 *
 * Modes :
 *   value | note           → entier : "16"  ; demi-point : "16,5"
 *   value | note:'/20'     → "16/20"  ou "16,5/20"
 *   value | note:'/5'      → "4/5"    ou "4,5/5"
 *   value | note:'2d'      → 2 décimales avec virgule : "14,58"
 *   value | note:'2d/20'   → "14,58/20"
 *
 * null / undefined / NaN  → 'N/A'
 */
@Pipe({ name: 'note', standalone: true, pure: true })
export class NotePipe implements PipeTransform {
  transform(
    value: number | string | null | undefined,
    option: string = ''
  ): string {
    if (value === null || value === undefined || value === '') return 'N/A';
    const n = typeof value === 'string' ? parseFloat(value) : value;
    if (isNaN(n)) return 'N/A';

    // Décomposer l'option en mode d'arrondi + suffixe éventuel
    // Ex. '2d/20'  → decimals=2, suffix='/20'
    // Ex. '/20'    → decimals=auto, suffix='/20'
    // Ex. '2d'     → decimals=2, suffix=''
    const match = option.match(/^(\d+d)?(\/.*)?$/);
    const decPart  = match?.[1];        // ex. '2d'
    const suffix   = match?.[2] ?? '';  // ex. '/20'

    let formatted: string;
    if (decPart) {
      const decimals = parseInt(decPart, 10);
      formatted = n.toFixed(decimals).replace('.', ',');
    } else {
      // Mode auto : entier → sans décimale, sinon 1 décimale (arrondi au 0,5)
      const rounded = Math.round(n * 2) / 2;
      formatted = rounded % 1 === 0
        ? String(Math.round(rounded))
        : rounded.toFixed(1).replace('.', ',');
    }

    return suffix ? formatted + suffix : formatted;
  }
}
