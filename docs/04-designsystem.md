# Designsystem

Ziel: ruhig, minimalistisch, konsistent und hochwertig. Die Oberfläche folgt einem festen Satz von Bausteinen; neue Seiten verwenden ausschliesslich diese.

## Grundlagen

* **Schrift:** Inter (variabel, lokal eingebunden), 13 px Basis in Tabellen und Listen, 14 px in Formularen.
* **Icons:** Boxicons (`bx`, lokal eingebunden). Es werden keine Emojis in der Oberfläche verwendet.
* **Marke:** Farben und Eckenradius kommen aus CSS-Variablen (`--c-primary`, `--c-secondary`, `--c-accent`, `--c-bg`, `--r`), die aus den Branding-Einstellungen erzeugt werden. Tailwind-Farben wie `primary`, `ink`, `mute`, `line`, `surface`, `sunken` verweisen darauf.
* **Hell und dunkel:** Klasse `dark` am `html`-Element; Voreinstellung der Plattform, pro Benutzer überschreibbar (Hell, Dunkel, System). Das Theme wird vor dem Rendern gesetzt, damit nichts flackert.
* **Bewegung:** Dezente Übergänge (150 bis 200 ms) bei Hover, Menüs und Seitenleisten. Schaltflächen haben bewusst **keine** Klick-Animation (kein Eindrücken), nur einen Hover-Effekt. `prefers-reduced-motion` wird respektiert.
* **Barrierefreiheit:** Sichtbarer Fokusring, Tastaturbedienung aller Menüs, `aria`-Beschriftungen auf Icon-Schaltflächen, Sprunglink zum Inhalt, ausreichende Kontraste in beiden Themes.

## Bausteine

| Klasse | Zweck |
| --- | --- |
| `btn`, `btn-primary`, `btn-secondary`, `btn-ghost`, `btn-danger`, `btn-sm` | Schaltflächen |
| `input`, `select`, `textarea`, `label`, `hint`, `check`, `check-round` | Formularelemente |
| `card`, `card-pad` | Flächen |
| `badge` | Kleine Kennzeichnungen (Status, Rollen, Zähler) |
| `menu`, `menu-item` | Dropdowns und Kontextmenüs |
| `seg` | Segmentierter Umschalter (Ansichten, Tabs) |
| `nav-item`, `nav-count` | Seitenleiste |
| `task-row`, `task-card` | Aufgabenzeile (Liste) und Karte (Board) |
| `msg`, `msg-tools` | Chat-Nachricht und Aktionsleiste |
| `drawer` | Seitenpanel für Aufgabendetails |

## Layout

* Feste Seitenleiste (260 px) mit Suche (Strg+K), Hauptnavigation, Workspaces und Benutzermenü; auf kleinen Bildschirmen ein ausklappbares Panel.
* Inhaltsbreite je Seite begrenzt (980 bis 1400 px) mit grosszügigem Weissraum.
* Aufgabendetails öffnen als Panel von rechts und sind per URL (`?task=ID`) verlinkbar.

## Tastenkürzel

`Strg+K` Befehlspalette, `N` neue Aufgabe, `G D` Dashboard, `G T` Meine Aufgaben, `G C` Chat, `G N` Benachrichtigungen, `G S` Einstellungen, `/` Suche, `?` Übersicht, `Esc` schliessen. Rechtsklick auf eine Aufgabe öffnet das Kontextmenü; Titel und Felder lassen sich direkt bearbeiten.
