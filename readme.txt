=== WP Auto Correction ===
Contributors: stefan
Tags: spelling, grammar, correction, dyslexia, languagetool
Requires at least: 6.4
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Korrigiert Tippfehler und prüft Verständlichkeit – automatisch, mit Rückfragen nur bei unklaren Fällen.

== Description ==

WP Auto Correction hilft Autorinnen und Autoren (z. B. mit Legasthenie), Beiträge und Seiten schnell von Tippfehlern zu befreien und Sätze verständlicher zu machen.

* Stufe 1: Rechtschreibung via LanguageTool (kostenlos)
* Stufe 2: Semantische Verständlichkeitsprüfung (Heuristik, Ollama oder Pro-KI)
* „Ähnliche Probleme genauso beheben“ speichert deine Entscheidungen als Muster
* Stufe 3 (geplant): Hilfe schon beim Tippen

== Installation ==

1. Plugin-Ordner nach `wp-content/plugins/wp-auto-correction` kopieren
2. Plugin unter „Plugins“ aktivieren
3. Unter Einstellungen → Auto Correction Sprache und Semantik wählen
4. Beitrag öffnen und „Text korrigieren“ klicken

== Changelog ==

= 1.1.0 =
* Semantische Verständlichkeitsprüfung (Heuristik / Ollama / OpenAI / Groq)
* Musterlernen: ähnliche Probleme genauso beheben
* Pipeline Rechtschreibung → Semantik
* Stub für Stufe 3 (Live-Schreibhilfe)

= 1.0.0 =
* Erste Version: LanguageTool-Korrektur, Auto-Apply, Rückfragen, Gutenberg- und Classic-UI
