# fambach.net — Umsetzung Erfolgskonzept

Stand: 2026-07-26  
Prinzipien: siehe `.cursor/rules/fambach-net-seriositaet.mdc`

## Schritt 1 — Positionierung & Startseite (erledigt)

**Status:** Live umgesetzt am 2026-07-26  
- Untertitel gespeichert  
- Beitrag `/willkommen/` (ID 1421) aktualisiert  
- Hub-Seite `/microcontroller/` (ID 7214) Intro korrigiert

### A) WordPress-Untertitel

Pfad: **Einstellungen → Allgemein → Untertitel**

```
Praxisnotizen zu Microcontrollern und Retro-Hardware
```

### B) Beitrag „Willkommen auf meinem Blog“

Pfad: **Beiträge → Willkommen auf meinem Blog** bearbeiten  
Direkt: `https://www.fambach.net/wp-admin/post.php?post=1421&action=edit`

Gutenberg-Inhalt (Code-Editor / alle Blöcke ersetzen):

```html
<!-- wp:paragraph -->
<p>Hier sammle ich Notizen zu Microcontrollern und Retro-Hardware: was bei mir funktioniert hat, was nicht, und wo die Quellen liegen.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>Beruf und Familie lassen oft Wochen oder Monate Pause. Deshalb schreibe ich Ergebnisse und Links auf — damit ich (und andere) nicht jedes Mal bei null anfangen.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>Zwei Einstiege:</p>
<!-- /wp:paragraph -->

<!-- wp:list -->
<ul class="wp-block-list">
<li><a href="https://www.fambach.net/microcontroller/">Microcontroller</a> — Arduino, ESP, Raspberry Pi und Peripherie</li>
<li><a href="https://www.fambach.net/category/retro/">Retro</a> — ISA-Karten, Nachbauten, Reparaturen, Treiberquellen</li>
</ul>
<!-- /wp:list -->

<!-- wp:paragraph -->
<p>Die Beiträge sind selektiv und folgen meinen aktuellen Projekten. Größere Themen sind oft in kurze, verlinkte Stücke geteilt — praktischer zum Schreiben, manchmal unbequemer zum Navigieren.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>Ich halte Beschreibungen bewusst knapp und ergänze sie mit Beispielcode, Fotos oder Quellen. Was bei mir selbstverständlich ist, muss für andere nicht klar sein: Kommentare und Kritik helfen. Der erste Kommentar wird freigeschaltet (Spamfilter, keine Zensur).</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>Rechtschreibung und Satzbau sind nicht meine Stärke. Ich lese gegen, korrigiere nach, und freue mich über Hinweise auf Fehler.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>Viel Spaß beim Stöbern.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>SFA</p>
<!-- /wp:paragraph -->
```

### C) Optional — Hub „Microcontroller“

Ersten Absatz ersetzen durch:

```
Hier die Einstiege zu meinen Microcontroller-Notizen. Schwerpunkt bisher: Arduino, Espressif (ESP) und Raspberry Pi — plus passende Peripherie.
```

### D) Englischer Untertitel (falls Mehrsprachigkeit)

```
Practical notes on microcontrollers and retro hardware
```

---

## Nächste Schritte (noch offen)

4. Signature-Projekt festlegen
5. GitHub ↔ Blog verknüpfen

## Schritt 3 — Artikel nachziehen (erledigt 2026-07-26)

### Voltage Blaster
URL: https://www.fambach.net/retro_pojekt-voltage-blaster/  
- Intro/Tippfehler, Authorship klar (Nachbau, kein eigener Entwurf)  
- GitHub-Link lesbar, Gerber-Link „GitHub Release v1.1“ statt „LINK“  
- Dokumentation → GitHub; Fazit „Ja“; Messhinweis; eBay mit Stand/Hinweis  
- Querverweis Sound Blaster 2.0; „belget“ → „belegt“

### DiskBuddy 64
URL: https://www.fambach.net/retro-projekt-disk-64buddy/  
- Anschluss-Tippfehler, Gerber-Link lesbar  
- **Bugfix:** `python3-serial` statt falschem `python3-tk` unter „No module named serial“  
- Aufbau-Formulierungen (UPDI, Reihenfolge, DIN-Stecker)

### SoundBlaster 2.0 (CT1350B)
URL: https://www.fambach.net/retro_sound-8bit-isa-soundblaster-2-0/  
- Intro/Fakten korrigiert; Handbuch-Hinweis „nicht hinterlegt“  
- Voltage-Blaster-Querverweis; Fazit-Tabelle „Beschreibung“  
- Kleine Reste in der Faktentabelle möglich: „Creativ“, „simmen Adress“, „286 pod.“ (manuell nachziehen, falls noch sichtbar)

## Schritt 4 — Signature-Projekt (umgestellt 2026-07-26)

**Wahl:** ESP32-CAM-Hub (nicht Voltage Blaster)  
**Warum:** deutlich ausführlicher (Pinouts, FTDI, Probleme inkl. Leser, HTTP-API, Streaming, Pan/Tilt, Folgeartikel). Passt zur Maker-/MCU-Zielgruppe. Alter ok, wenn Stand ehrlich gekennzeichnet ist.

**Anker-URL:** https://www.fambach.net/esp32-cam-modul/ (Post-ID 4757)

### Hub-Struktur

| Rolle | URL |
|--------|-----|
| Einstieg / Referenz | `/esp32-cam-modul/` |
| Viewer | `/ttgo-ts-v1-2-als-video-monitor-fur-mjpeg/` |
| NVR | `/raspberry-pi-als-nvr-mit-shinobi/` |
| Variante | `/vorschau-lilygottgo-t-kamera-esp32-2/` |

Voltage Blaster bleibt Retro-Querverweis, kein Marken-Anker.

### Live-Nachzug ESP32-Cam (Soll)

- Stand-Hinweis oben (2019 / Update 2023; Toolchain kann abweichen)
- Hub-Links zu Viewer / Shinobi / T-Kamera
- Kleine Tippfehler nur bei Gelegenheit

## Schritt 5 — GitHub ↔ Blog

Siehe `docs/github-profil-readme-entwurf.md` (ESP32-CAM als Anker).
