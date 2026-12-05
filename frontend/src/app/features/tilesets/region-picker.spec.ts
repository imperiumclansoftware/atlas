import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Region } from '../../core/api';
import { RegionPicker } from './region-picker';

const regions: Region[] = [
  { id: 'europe', name: 'Europe', parent: null, iso: [] },
  { id: 'france', name: 'France', parent: 'europe', iso: ['FR'] },
  { id: 'rhone-alpes', name: 'Rhône-Alpes', parent: 'france', iso: [] },
];

describe('RegionPicker', () => {
  let fixture: ComponentFixture<RegionPicker>;

  beforeEach(() => {
    fixture = TestBed.createComponent(RegionPicker);
    fixture.componentRef.setInput('regions', regions);
    fixture.detectChanges();
  });

  it('cherche sans tenir compte des accents et coche la région trouvée', async () => {
    const picker = fixture.componentInstance as unknown as { query: { set(v: string): void } };
    picker.query.set('rhone');
    fixture.detectChanges();
    await fixture.whenStable();

    const checkbox = fixture.nativeElement.querySelector('input[type=checkbox]') as HTMLInputElement;
    expect(fixture.nativeElement.textContent).toContain('(Europe › France)');
    checkbox.click();
    expect(fixture.componentInstance.selected()).toEqual(['rhone-alpes']);
  });

  it('déplie l’arbre avec un bouton aria-expanded', () => {
    const toggle = () => fixture.nativeElement.querySelector('button.deplier[aria-label="Déplier France"]') as HTMLButtonElement | null;
    // Europe est dépliée au départ, France ne l'est pas.
    expect(toggle()?.getAttribute('aria-expanded')).toBe('false');
    toggle()?.click();
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Rhône-Alpes');
  });

  it('retire les sous-régions d’une région cochée et les montre comme incluses', () => {
    fixture.componentInstance.selected.set(['rhone-alpes']);
    fixture.detectChanges();
    const box = (label: string) =>
      [...(fixture.nativeElement.querySelectorAll('label') as NodeListOf<HTMLLabelElement>)].find((l) => l.textContent?.trim().startsWith(label))?.querySelector('input') as HTMLInputElement;
    box('Europe').click();
    fixture.detectChanges();
    expect(fixture.componentInstance.selected()).toEqual(['europe']);
    expect(box('France').checked).toBe(true);
    expect(box('France').disabled).toBe(true);
  });
});
