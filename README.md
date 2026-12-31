# 🌅 Slunce – kde je právě teď?

Jednoduchá PHP stránka, která vizualizuje aktuální polohu slunce na 24hodinové timeline. Zobrazuje časy východu a západu slunce pro Prahu (výchozí) nebo pro aktuální polohu uživatele zjištěnou z prohlížeče.

![PHP](https://img.shields.io/badge/PHP-8.0%2B-777BB4?logo=php&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?logo=bootstrap&logoColor=white)
![jQuery](https://img.shields.io/badge/jQuery-3.7-0769AD?logo=jquery&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-green)

---

## ✨ Funkce

- 🌍 **Výchozí poloha Praha** – stránka funguje hned po nahrání, není potřeba nic nastavovat
- 📍 **Tlačítko "Aktuální poloha"** – zjistí GPS z prohlížeče a přepočítá východ/západ slunce
- 🏙️ **Reverse geocoding** – z GPS se automaticky zjistí název města (BigDataCloud API, bez API klíče)
- 🕐 **24hodinová timeline** – progres bar od půlnoci do půlnoci s plynulým gradientem:
  - 🌑 tmavě modrá = noc
  - ☀️ žlutá = den
  - 🌑 tmavě modrá = noc
- 🎨 **Dynamické pozadí** – stránka se plynule přebarvuje podle fáze dne (±5 minut kolem východu/západu)
- 🌞 **Pozice slunce/měsíce** – ikona se pohybuje po timeline podle aktuálního času, každou sekundu se aktualizuje
- 🌙 **Ikona slunce/měsíce** – přes den září slunce, v noci svítí měsíc
- 🌐 **Podpora časových pásem** – funguje kdekoli na světě, časy se zobrazí v místním pásmu
- 🔄 **Přechod přes půlnoc** – stránka se automaticky obnoví, aby načetla nová data pro nový den
- 🛡️ **Ošetření chyb** – pokud geolokace selže, stránka zůstane zobrazovat Prahu bez chybových hlášek

---

## 🚀 Instalace

Stačí soubor nahrát na libovolný PHP server (PHP 8.0+).
