# Form Builder — design handoff (admin UI)

Pacote de design da interface do admin do plugin. Copie esta pasta para dentro do repositório (sugestão: `docs/design/`) para consultar no VS Code ou dar como contexto ao Claude Code.

Canvas original (editável): https://claude.ai/artifact/Gs2fyj61Me484TFdq4ToFp

## O que tem aqui

| Caminho | Conteúdo |
|---|---|
| [`HANDOFF.md`](HANDOFF.md) | Sistema de design: princípios, tokens, mapa de componentes `@wordpress/components`, padrões de interação, drag-and-drop, acessibilidade |
| [`SCREENS.md`](SCREENS.md) | Especificação de cada tela: estrutura, comportamentos, estados e mapeamento para o schema e a REST API do SDD |
| `screenshots/` | 50 PNGs (2×, 1440 px de largura lógica) com as telas e as variações de estado |
| `tokens/tokens.css` | Variáveis CSS `--fb-*` prontas para importar no app React, com escopo `.fb-admin` |
| `tokens/tokens.json` | Os mesmos tokens em JSON |
| `prototypes/*.dc.html` | O código-fonte dos protótipos do canvas. São referência de layout, medidas e estilos, **não** código de produção: usam o formato de componentes do canvas (`{{ }}`, `<sc-for>`, `<sc-if>`) e só renderizam lá |

## Índice das screenshots

| # | Tela | Arquivos |
|---|---|---|
| 01 | Forms dashboard | `01-forms-dashboard` |
| 02 | Template library | `02-new-form-templates`, `02b-…-survey` |
| 03 | Builder — Fields | `03` email selecionado · `03b` radio + Validation · `03c` heading · `03d` unsaved · `03e` vazio |
| 04 | Field picker | `04` aberto · `04b` hover em campo Pro · `04c` busca |
| 05 | Preview responsivo | `05` tablet · `05b` mobile |
| 06 | Builder — Style | `06` Soft Card · `06b` Minimal · `06c` Bold · `06d` Outline · `06e` Glass · `06f` Dark · `06g` aviso "keep changes" · `06h` todos os grupos abertos |
| 07 | Builder — Settings | `07` Notifications · `07b` General · `07c` Confirmation · `07d` Behavior · `07e` Privacy |
| 08 | Entries | `08` · `08b` seleção em massa |
| 09 | Settings globais | `09` Spam · `09b` Email · `09c` Privacy · `09d` Plan · `09e` Advanced |
| 10 | Conversational | `10` pergunta + mídia à esquerda · `10b` welcome · `10c` recall · `10d` mídia à direita · `10e` mídia de fundo · `10f` ending com redirect |
| 11 | States | `11-states` |
| 12 | Drag and drop | `12-drag-and-drop` |
| 13 | Bloco no Gutenberg | `13-gutenberg-form-block` |
| 14 | Pro — Lógica condicional | `14` teste (visível) · `14b` teste (oculto) · `14c` edição |
| 15 | Pro — Multi-step e campos visuais | `15` page break · `15b` barra de progresso · `15c` cards selecionados · `15d` visão do visitante |
| 16 | Handoff visual | `16-handoff-tokens-components` |

## Como usar com o Claude Code

Com a pasta em `docs/design/`, um bom começo para a fase 2 do SDD (Builder):

```
Leia docs/design/README.md, HANDOFF.md e SCREENS.md (seção 3) e veja as
screenshots 03*.png e 04*.png. Monte o app React do builder em admin/src/
com @wordpress/scripts, @wordpress/components e @dnd-kit, usando
docs/design/tokens/tokens.css. Comece pelo layout (toolbar, canvas,
painel) e pela seleção de campos; deixe drag-and-drop para o passo seguinte.
```

Dica: peça uma tela por vez e anexe só as screenshots daquela seção. O resultado sai mais fiel do que com todas as imagens de uma vez.

## Pontos em aberto

- Nome do produto: a UI usa "Forms" como placeholder.
- Confirmar `--wp-admin-theme-color` e `--wp-components-color-accent` na versão instalada de `@wordpress/components`. Componentes `__experimental*` podem mudar de nome.
- A API precisa de três agregações que o SDD ainda não prevê: entradas por dia (sparkline do dashboard), contadores de spam (settings globais) e `settings.progress` para o estilo do multi-step.
- Os valores de drag-and-drop (4 px, 250 ms) são pontos de partida e devem ser ajustados em teste real.
