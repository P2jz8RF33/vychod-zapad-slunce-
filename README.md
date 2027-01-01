# 🌅 Slunce & počasí – kde je právě teď?

Jednoduchá PHP stránka, která vizualizuje aktuální polohu slunce na 24hodinové timeline, zobrazuje aktuální počasí, předpověď na celý den s grafem a přidává jemné animované pozadí podle počasí. Výchozí poloha je Praha, ale jedním kliknutím si stránka zjistí tvou skutečnou polohu z prohlížeče.

![100% AI Vibecoded Slop](https://img.shields.io/badge/100%25-AI%20vibecoded%20slop-ff6347?logo=php&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.0%2B-777BB4?logo=php&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?logo=bootstrap&logoColor=white)
![jQuery](https://img.shields.io/badge/jQuery-3.7-0769AD?logo=jquery&logoColor=white)
![Chart.js](https://img.shields.io/badge/Chart.js-4.4-FF6384?logo=chartdotjs&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-green)

---

## ✨ Funkce

### Astronomie & čas
- 🌍 **Výchozí poloha Praha** – stránka funguje hned po nahrání, není potřeba nic nastavovat
- 📍 **Tlačítko "Získat aktuální polohu"** – zjistí GPS z prohlížeče a přepočítá východ/západ slunce
- 🏙️ **Reverse geocoding** – z GPS se automaticky zjistí název města (BigDataCloud API, bez API klíče)
- 🕐 **24hodinová timeline** – progres bar od půlnoci do půlnoci s plynulým gradientem:
  - 🌑 tmavě modrá = noc
  - ☀️ žlutá = den
  - 🌑 tmavě modrá = noc
- 🌞 **Pozice slunce/měsíce** – ikona se pohybuje po timeline podle aktuálního času (každou sekundu)
- 🌙 **Ikona slunce/měsíce** – přes den září slunce, v noci svítí měsíc
- 🎨 **Dynamické pozadí** – stránka se plynule přebarvuje podle fáze dne (±5 minut kolem východu/západu)
- ☁️ **Barva pozadí podle oblačnosti** – zatažený den je šedomodrý, jasný den světle cyan
- 🌐 **Podpora časových pásem** – funguje kdekoli na světě, časy se zobrazí v místním pásmu
- 🔄 **Přechod přes půlnoc** – stránka se automaticky obnoví, aby načetla nová data pro nový den
- 🛡️ **Ošetření chyb** – pokud geolokace selže, stránka zůstane zobrazovat Prahu bez chybových hlášek

### Počasí & předpověď
- 🌦️ **Open-Meteo API** – aktuální počasí + hodinová předpověď (zdarma, bez API klíče, pokrývá celou Evropu)
- 📊 **Čtyři klíčové časy** – východ, poledne, západ, půlnoc (půlnoc je zcela vpravo, konec dne)
- 🌡️ **Graf teploty, tlaku, oblačnosti a srážek** – Chart.js, jeden den od půlnoci do půlnoci (stejně jako timeline)
- 📉 **Vlastní Chart.js plugin** – svislá oranžová čára "teď" + overlay minulosti (bílá 28 % → data pod ní ~72 %)
- 🎨 **Klikatelná legenda pod grafem** – přepínání viditelnosti jednotlivých datasetů
- 🧊 **Oblačnost jako šedá výplň** – vidíš, kdy je jasno a kdy zataženo
- 💧 **Srážky jako modré sloupce** – výška odpovídá mm/h, stopové srážky (< 0,1 mm) zobrazené jako malý sloupec
- 🕐 **Synchronizace aktuální hodiny** – pokud `current.precipitation` > hodinová hodnota, přepíše se aktuální hodina v grafu
- 🔍 **Stopové srážky** – když kód říká déšť/sníh, ale úhrn je 0, nastaví se 0,1 mm a zobrazí `< 0,1 mm`

### Animované pozadí
- 🌧️ **Déšť** – padající čárky podle WMO kódu (mrholení → slabý → střední → silný déšť)
- ❄️ **Sníh** – poletující kolečka s houpáním, barva podle dne/noci
- ⚡ **Bouřka** – hustý déšť + občasná bliknutí celé obrazovky
- ⭐ **Jasná noc** – blikající hvězdy
- ☁️ **Zataženo** – plovoucí mraky jako klastr kruhů
- 🌫️ **Mlha** – rozmazané opacity bloby
- 🎚️ **Přepínač animací** – tlačítko ✦ v pravém dolním rohu (stav v `localStorage`)
- 🔗 **URL override** – `?anim=0` vypne, `?anim=1` zapne (priorita nad localStorage)
- 💡 **HiDPI canvas** – devicePixelRatio scaling (ostré částice na Retina displeji)
- 📱 **Responzivita** – na mobilech (šířka < 768 px) méně částic
- 👁️ **Pauza při skryté kartě** – `visibilitychange` šetří CPU/baterku
- 🎬 **Respektuje `prefers-reduced-motion`?** – výchozí je animace zapnutá, ale uživatel ji může vypnout tlačítkem

### Testování & debug
- 🧪 **`?pocasi=jasno|polojasno|zatazeno|mlha|dest|snih|bourka`** – testovací override přepíše aktuální i hodinová data (cloud_cover, precipitation, weather_code)
- 🐛 **Console logy** – testovací mapa, stav override, aktuální počasí, efekt pozadí, hodnoty v grafu

---

## 🚀 Instalace

Stačí soubor nahrát na libovolný PHP server (PHP 8.0+).

### 1. Naklonuj repozitář

```bash
git clone https://github.com/tvoje-jmeno/slunce.git
cd slunce