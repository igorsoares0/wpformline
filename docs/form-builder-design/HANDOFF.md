# Handoff — Sistema de design do admin

Este documento descreve **como a interface do admin deve ser construída**: tokens, componentes, padrões de interação e regras. As telas, uma a uma, estão em [`SCREENS.md`](SCREENS.md). A arquitetura, o schema e a API estão no SDD do plugin.

> **Escopo:** só o app React do admin (`admin/src/`). O formulário renderizado no site (PHP + JS vanilla) segue o objeto `style` do schema e **não** usa estes tokens.

---

## 1. Princípios

1. **Ferramenta de design, não plugin de WordPress.** O builder abre em tela cheia, com identidade própria. Dashboard, Entradas e Configurações ficam dentro do wp-admin (barra e menu do WP visíveis) e usam a mesma linguagem visual.
2. **O editor e o formulário nunca se parecem.** O admin usa Geist + persimmon. O preview do formulário usa as fontes do tema e o preset escolhido, para o usuário ver exatamente o que vai para o site.
3. **Neutros fazem o trabalho.** O accent (`--fb-accent`) marca só **seleção, foco e mudança** (unsaved). Nunca decoração.
4. **Hierarquia por tipografia**, não por caixas coloridas. Superfícies separadas por um ring de 1 px a 5% de tinta, não por bordas.
5. **Divulgação progressiva.** O básico fica visível; o avançado, em seções recolhíveis com resumo à direita quando fechadas.
6. **Pro é uma palavra, não um muro.** Label "PRO" (10 px, caps, `--fb-accent-ink`); modal de upgrade só quando o usuário tenta usar. Sem banners, sem notices.
7. **Desfazer em vez de confirmar.** Excluir e mover mostram um toast com *Undo*; confirmação modal só para ações irreversíveis (ex.: esvaziar lixeira).

---

## 2. Tokens

Fonte da verdade: [`tokens/tokens.css`](tokens/tokens.css) (também em [`tokens/tokens.json`](tokens/tokens.json)). Tudo fica em escopo dentro de `.fb-admin`.

### Cor

| Token | Hex | Uso |
|---|---|---|
| `--fb-bg` | `#F4F3F0` | fundo do workspace |
| `--fb-surface` | `#FFFFFF` | painéis, folha do form, tabelas |
| `--fb-surface-2` | `#FAF9F7` | insets, hover de linha, caixas de info |
| `--fb-fill` | `#F1F0EC` | trilho de segmented, chips, tiles de glyph |
| `--fb-fill-active` | `#E9E7E2` | item de nav / filtro ativo |
| `--fb-line` | `#E7E5E0` | hairlines, borda de painel |
| `--fb-line-input` | `#E2E0DA` | borda de input |
| `--fb-ink` | `#1C1B19` | texto, botão primário, toolbar do campo selecionado |
| `--fb-ink-2` | `#57544E` | texto secundário, labels |
| `--fb-ink-3` | `#6E6A63` | texto apagado (≥ 4.5:1 no fundo) |
| `--fb-accent` | `#E0542C` | anel de seleção, toggle ligado, ponto "unsaved" |
| `--fb-accent-ink` | `#B5401C` | links, label PRO |
| `--fb-accent-soft` | `#FBEAE3` | badges, chips de smart tag, contagem de não lidas |
| `--fb-success` | `#2F7A4F` | salvo, ativo, verificado |
| `--fb-pending` | `#C9A227` | salvando |

### Tipografia

- **Geist** para a interface; **Geist Mono** para tudo que o usuário pode copiar: IDs de campo, shortcodes, smart tags, URLs, contagens.
- Empacotar as fontes no plugin (`@fontsource-variable/geist`, `@fontsource-variable/geist-mono`) — **sem Google Fonts**, por causa da revisão do wp.org.

| Estilo | Spec | Onde |
|---|---|---|
| display | 600 · 40/1.05 · −0.035em | título de página (Forms, What are you building?) |
| title | 600 · 26/1.2 · −0.025em | título de seção em Settings |
| heading | 600 · 15 · −0.01em | nome do form na lista, título de painel |
| body | 400 · 14/1.5 | padrão |
| secondary | 400 · 13 · ink-3 | metadados, ajuda |
| label | 500 · 12 · ink-2 | labels de input no painel |
| mono | 400 · 11–13 · Geist Mono | IDs, shortcodes, smart tags |
| caps | 600 · 10 · +0.05em · uppercase | PRO, cabeçalhos de grupo no picker |

### Forma, espaço, profundidade

- **Raio:** 4 (chips, kbd) · 6 (botões, inputs) · 8 (cards em painel, trilhos) · 10 (superfícies) · 12 (diálogos, folha do form).
- **Espaço:** base 4 px → 4, 8, 12, 16, 20, 24, 32, 48. Padding de painel = 20; seções de página = 24; blocos maiores = 32/48.
- **Alturas:** toolbar do builder 52 · botões 32 (toolbar) / 36 (página) · inputs de painel 34 · opções de segmented 28 · alvos de toque ≥ 44 no mobile.
- **Elevação:** `--fb-ring` em toda superfície · `--fb-sheet` na folha do formulário · `--fb-float` em popovers e modais. Nada mais tem sombra.

---

## 3. Mapa de componentes

"Restyle" = override com escopo em `.fb-admin` sobre o componente do WP. "Custom" = componente próprio sobre primitivas. **Nunca fazer fork** de `@wordpress/components`.

| Elemento | Base | Abordagem | Notas |
|---|---|---|---|
| Botão primário | `Button variant="primary"` | Restyle | fundo `--fb-ink`, raio 6, altura 32/36. Desabilitado = `--fb-disabled-bg` + ink-3 (significa "nada para salvar") |
| Botão secundário | `Button variant="secondary"` | Restyle | borda 1 px `--fb-line-input`, sem azul do WP |
| Botão de ícone | `Button` + `icon` + `label` | Restyle | 30–32 px, sempre com `aria-label` e Tooltip |
| Inputs | `TextControl`, `TextareaControl` | Restyle | 34 px, raio 6, label 12/500 acima |
| Toggle | `ToggleControl` | Restyle | trilho accent quando ligado, label sempre visível |
| Segmented | `__experimentalToggleGroupControl` | Restyle | abas do builder, larguras, devices, presets. Trilho `--fb-fill`, pílula branca elevada |
| Seções recolhíveis | `PanelBody` | Restyle | sem borda em volta; hairline entre seções; resumo à direita quando fechada |
| Select | `SelectControl` | Restyle | select nativo nas regras de lógica (rápido e acessível) |
| Slider | `RangeControl` | Restyle | raio do formulário; valor em mono ao lado do label |
| Cores | `ColorPalette` + `ColorPicker` | Restyle | swatches redondos de 26 px, ring no selecionado |
| Menu overflow | `DropdownMenu` | As is | |
| Modal | `Modal` | Restyle | só upgrade e confirmações destrutivas; raio 12; `--fb-float` |
| Toasts | `SnackbarList` (store `core/notices`) | Restyle | fundo `--fb-ink`; ação Undo em toda mudança destrutiva |
| Field picker | `Popover` + `SearchControl` + `Composite` | Custom | `Composite` dá navegação por setas na lista de 2 colunas |
| Canvas do form | `@dnd-kit/sortable` + `DragOverlay` | Custom | ver §5 |
| Tabela de entradas | `@wordpress/dataviews` (opcional) | Custom | estilo de linha próprio |
| Ícones | `@wordpress/icons` + set próprio | Custom | stroke 1.75, 16 px; tipos de campo usam **tiles de glyph em mono** (`Aa`, `@`, `¶`, `31`, `▾`…) no lugar de ícones |

Exemplo de override:

```scss
.fb-admin .components-button.is-primary {
  background: var(--fb-ink);
  border-radius: var(--fb-radius-sm);
  &:disabled { background: var(--fb-disabled-bg); color: var(--fb-ink-3); }
}
```

---

## 4. Padrões de interação

### Seleção no canvas
- Campo selecionado: `box-shadow: var(--fb-selection)` + fundo `--fb-accent-tint`, com 10 px de respiro (padding 10 / margin −10, para não deslocar o layout).
- **Toolbar contextual** escura (`--fb-ink`, 28 px) flutua 34 px acima do campo: alça de arrastar · nome do tipo · largura (Full ½ ⅓ ⅔) · ↑ ↓ · duplicar · inserir abaixo · excluir.
- O painel de propriedades da direita sempre reflete o campo selecionado. As edições aparecem no canvas **a cada tecla**.

### Salvamento
- O status ao lado do nome do formulário tem quatro estados: `Saved` (ponto verde) → `Unsaved changes` (ponto accent) → `Saving…` (ponto amarelo pulsando) → `Saved just now`.
- O botão **Update** só fica ativo com mudanças pendentes. Em erro, uma faixa inline explica a causa e oferece *Retry*, e as mudanças ficam mantidas na aba.
- Atalho: ⌘/Ctrl+S.

### Inserir campos
- **`/`** abre o picker em qualquer lugar do canvas. Também abre por "+ Add field", pelo `+` da toolbar do campo e pelos atalhos do estado vazio.
- O picker é busca + grupos (Basic, Choice, Layout, More fields/Pro) + painel de preview à direita. ↵ insere abaixo do campo selecionado.
- Campos Pro aparecem com cadeado. O clique mostra o upsell **dentro do preview**; não insere nem abre modal.

### Progressive disclosure no painel
- Ordem fixa: Básico (label, descrição, placeholder, opções, required, largura) → *Default value* → *Validation* → *Conditional logic* (PRO) → *Advanced* (field key, CSS class).
- Quando fechada, a seção mostra um resumo à direita (ex.: "None").

### Style
- Clicar num preset troca o preview na hora. Se o usuário já ajustou cor ou raio, aparece um aviso inline: **Keep my changes / Use preset as is** (regra do SDD).
- Presets Pro podem ser **pré-visualizados** livremente; só publicar com eles exige plano.

---

## 5. Drag and drop (@dnd-kit)

Referência visual: `screenshots/12-drag-and-drop.png`.

| Parâmetro | Valor |
|---|---|
| Ativação (mouse) | `PointerSensor` com `activationConstraint: { distance: 4 }` — clique continua selecionando |
| Ativação (toque) | `TouchSensor` com `delay: 250, tolerance: 5` — rolar não inicia arraste |
| Teclado | `KeyboardSensor` + `sortableKeyboardCoordinates`; Espaço levanta/solta, ↑↓ movem, Esc cancela |
| Colisão | `closestCenter` + snap para colunas (6 colunas internas → ⅓ ½ ⅔ 1/1) |
| Overlay | `DragOverlay`: card branco, `rotate(-1.5deg)`, `--fb-float`, opacidade 0.97 |
| Origem | placeholder tracejado do **mesmo tamanho** (nada se move durante o arraste) |
| Indicador | uma linha accent de 2 px com um círculo na ponta esquerda |
| Soltar ao lado | metade de destino com borda accent + rótulo "Place beside · ½"; os dois campos viram ½ |
| Redimensionar | alça na borda direita do campo selecionado; guias de coluna aparecem; snap em ⅓ ½ ⅔ Full |
| Depois de soltar | 150 ms de transição; o campo fica selecionado com tint breve; toast "Moved X below Y · Undo" |
| Anúncios | `announcements` customizados em linguagem simples: "Picked up Budget. Position 4 of 8." |

---

## 6. Acessibilidade

- Todo controle tem label visível; botões só com ícone usam `aria-label` + Tooltip.
- Contraste: texto ≥ 4.5:1 (inclusive os cinzas de 11–12 px). `--fb-ink-3` foi escolhido para passar sobre `--fb-bg`.
- Toggles: `aria-pressed`. Seções recolhíveis: `aria-expanded`. Status de salvamento: `role="status"`. Erros: `role="alert"`.
- Foco visível em tudo, usando o ring do accent.
- `prefers-reduced-motion` zera as durações (já tratado em `tokens.css`).
- No mobile, os alvos de toque têm ≥ 44 px; o painel de propriedades vai para baixo do canvas.

---

## 7. Responsivo

- Breakpoint principal: abaixo de ~900 px, o layout canvas + painel vira coluna (o painel desce).
- O builder continua utilizável em tablet. No celular, ele serve para revisar e fazer edições rápidas.
- Tabelas largas (Forms, Entries) rolam na horizontal dentro do próprio card.
- O preview tem três larguras: Desktop (folha de 720 px), Tablet (768 px), Mobile (375 px). No mobile, todos os campos ficam em largura total.

---

## 8. Conteúdo e microcopy

- Interface em inglês (regra do SDD), frases curtas, sem jargão técnico. Erros dizem a **causa** e o **próximo passo**; o detalhe técnico vai numa linha em mono para o suporte.
- Os estados vazios sempre oferecem uma ação ("Start with a field", "Share the form").
- Nomes no singular e concretos: "Update", "Send test email", "Add condition".
