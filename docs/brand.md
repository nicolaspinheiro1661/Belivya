# Belivya, identidade visual

**Belivya** é o sistema de gestão para clínicas de estética.

**Slogan:** Sua clínica. Sua gestão. Sua evolução.

Direção: minimalista e premium. Muito espaço em branco, superfícies quentes
(branco, champagne, bege) e um único acento em dourado suave. Títulos em serifa
elegante; interface em sans-serif limpa.

## Onde a identidade vive no código

| O quê | Arquivo |
|---|---|
| Cores e fontes (tokens) | `resources/css/app.css` (`@theme`) |
| Fonte de títulos | `vite.config.js` (Cormorant Garamond via Bunny Fonts) |
| Nome, slogan, descrição, cor do tema | `config/app.php` (`name`, `slogan`, `description`, `theme_color`) e `APP_NAME` no `.env` |
| Símbolo (SVG, herda `currentColor`) | `resources/views/components/app-logo-icon.blade.php` |
| Logo (símbolo + nome) | `resources/views/components/app-logo.blade.php` |
| Favicon e ícone iOS | `public/favicon.svg`, `public/favicon.ico`, `public/apple-touch-icon.png` |
| Metadados (title, Open Graph, theme-color) | `resources/views/partials/head.blade.php` |

## Paleta

Os tons neutros do Tailwind (`zinc-*`) foram recoloridos para bege e champagne,
então todo componente Flux e toda classe `zinc-*` existente já segue a marca.

| Papel | Token | Hex |
|---|---|---|
| Branco quente (fundo) | `zinc-50` | `#FBF9F6` |
| Champagne | `champagne` / `brand-100` | `#F5ECD7` |
| Bege sofisticado | `beige` / `zinc-200` | `#EBE3D6` |
| Dourado suave (decorativo) | `gold` / `brand-400` | `#C9A45C` |
| Dourado de ação (botões, links) | `brand-700` (`accent`) | `#775929` |
| Texto principal | `zinc-900` | `#1F1B17` |
| Texto secundário | `zinc-600` / `zinc-500` | `#5C5244` / `#776A58` |

Escala completa `brand-50` a `brand-950` em `app.css`.

### Contraste (WCAG 2.1 AA)

O dourado claro **não** serve para texto sobre fundo claro. Regras:

- Texto ou ícone dourado sobre fundo claro: `brand-700` ou mais escuro (6,2:1 ou mais).
- Botão dourado com texto branco: `brand-700` (6,5:1). `brand-600` é o mínimo (5,0:1).
- `brand-300`/`brand-400` só como decoração (linhas, brilhos, fundos), ou
  como texto sobre fundo escuro no modo escuro.
- Texto secundário: `zinc-500` passa sobre branco, `zinc-50` e `zinc-100`.

## Tipografia

- **Títulos e marca:** Cormorant Garamond 500/600, utilitário `font-display`.
  O nome usa `brand-wordmark` (600, espaçamento 0,06em).
- **Interface e texto:** Instrument Sans 400/500/600.

## Logo

Símbolo: lótus de três pétalas sobre um arco suave (cuidado, beleza e
evolução). Usar em `brand-600` sobre `champagne`, ou em `brand-300` no modo
escuro. Nunca distorcer nem aplicar sobre fundo que reduza o contraste.

## Voz

Sofisticada, acolhedora e direta. Frases curtas, sem exageros. Não usar
travessão (—) nos textos de marketing (há teste automatizado para isso).
