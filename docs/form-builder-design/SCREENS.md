# Telas

Especificação tela a tela. Cada seção lista as screenshots (`screenshots/`), o protótipo de referência (`prototypes/`), a estrutura, os comportamentos e como a tela conversa com o schema e a REST API do SDD.

O conteúdo de exemplo é fictício (o estúdio "Northlight Studio"). Os tokens e componentes estão em [`HANDOFF.md`](HANDOFF.md).

---

## 1. Forms dashboard

`01-forms-dashboard.png` · `prototypes/Main.dc.html`

**Contexto:** dentro do wp-admin (barra do WP e menu recolhido visíveis). Item de menu "Forms".

**Estrutura**
- **Nav do plugin** (60 px, links de texto sem ícones): *All forms* · *Entries* (badge com as não lidas) · *Settings*. À direita: Docs e "Free plan · See Pro".
- **Cabeçalho:** título "Forms" (display) e a linha "6 forms · 1,284 entries in the last 30 days, 17 unread". À direita: busca + botão primário **New form**.
- **Filtros:** All / Active / Drafts com contagem, e ordenação "Last edited".
- **Lista** (uma superfície, linhas com hairline, sem cards por linha), com as colunas:
  - **Name**: nome do form, mais shortcode em mono e quantidade de campos;
  - **Mode**: Classic ou Conversational (+PRO);
  - **Status**: ponto verde (Active) ou cinza (Draft);
  - **Entries · last 14 days**: sparkline de 14 barras, com as 3 últimas em accent se houver tendência, total em mono e badge "N new";
  - **Edited**: data relativa;
  - **Ações**: aparecem no hover (ver entradas, duplicar, mais).
- **Rodapé:** dicas de embed (bloco ou shortcode, página própria `/form/{slug}`).

**Comportamento:** clicar no nome abre o builder; clicar no badge "new" abre as entradas já filtradas. As ações de linha ficam com opacidade 0.35 até o hover.

**Dados:** `GET /fb/v1/forms` precisa devolver por form `entries_total`, `entries_unread` e `entries_daily_14d[]` (agregação nova, não prevista no SDD), além de `mode`, `status`, `modified` e o número de campos. Status: `publish` = Active, `draft` = Draft.

---

## 2. New form — template library

`02-new-form-templates.png`, `02b-new-form-templates-survey.png` · `prototypes/NewForm.dc.html`

- Tela cheia com botão de fechar (volta ao dashboard). Título "What are you building?" + busca.
- **Dois inícios em branco:** *Blank form* e *Blank conversational* (PRO).
- **Categorias** na lateral com contagem: All, Contact, Newsletter, Lead generation, Quote request, Survey, Registration, Booking.
- **Grade de templates:** cada miniatura é uma **renderização real do formulário** no preset sugerido (não uma ilustração), com nome, "N fields · Preset" e PRO quando for o caso. No hover, aparece o botão **Use template**.

**Dados:** templates vêm de `assets/templates/*.json` (filtro `fb_form_templates`). A miniatura pode ser a imagem WebP empacotada ou renderizada a partir do JSON com os mesmos componentes do preview. "Use template" chama `POST /fb/v1/forms` com o template e abre o builder.

---

## 3. Builder — Fields

`03-builder-fields.png` (email selecionado), `03b-…-radio-selected.png` (opções + Validation aberta), `03c-…-heading-selected.png`, `03d-…-unsaved.png`, `03e-builder-empty.png` · `prototypes/BuilderFields.dc.html`

**Layout:** toolbar (52 px) · canvas (flex) · painel de propriedades (~340 px). Tela cheia, fora do layout do wp-admin.

**Toolbar**
- **Esquerda:** ← Forms · nome editável (input sem borda; a borda aparece no hover/foco) · status de salvamento.
- **Centro:** segmented **Fields | Style | Settings**.
- **Direita:** modo ("Classic ▾", que troca para Conversational) · **Preview** (abre a página `/form/{slug}` numa aba) · **Update** · overflow (Duplicate, Copy shortcode, Export JSON, Delete).

**Canvas**
- Linha de contexto em mono ("Inherits theme fonts · Soft Card preset") e seletor de dispositivo Desktop/Tablet/Mobile com a largura.
- **Folha do formulário** centralizada (720 px no desktop), renderizada com o preset e as fontes do tema. Grid de 6 colunas: `1/1` = 6, `1/2` = 3, `1/3` = 2, `2/3` = 4.
- Cada bloco tem um alvo de clique que seleciona. O selecionado ganha o anel e a toolbar contextual (ver HANDOFF §4).
- No fim: "+ Add field /" (tracejado), o botão de envio do formulário e a nota de privacidade.
- **Estado vazio** (`03e`): "Start with a field" com atalhos + Name, + Email, + Message, e "Browse all fields /".

**Painel de propriedades** (o conteúdo depende do tipo)
- **Cabeçalho:** tile do glyph · "Email field" · id em mono (`f_b2`) · duplicar · excluir.
- **Básico:** Label · Description (opcional) · Placeholder · **Options** (select/radio/checkbox: linhas com alça, input e remover, mais "+ Add option") · Required (toggle) · Width (segmented com mini ícones de proporção).
- **Recolhíveis:** Default value · Validation (muda por tipo: email = mensagem de erro; text = min/max length + pattern; number = min/max/step; date = earliest/latest; choice = aviso de validação no servidor) · Conditional logic (PRO) · Advanced (Field key em mono + explicação de `{field:key}`, CSS class).
- **Heading:** Title + Description, sem required nem largura.

**Dados:** o schema é a única fonte da verdade.
- O painel edita `fields[i]` (`label`, `desc`, `placeholder`, `required`, `width`, `options`, `name`).
- Duplicar gera um novo `id` imutável.
- Update → `PUT /fb/v1/forms/{id}`. Erro 4xx/5xx → faixa de erro (ver `11-states.png`).

---

## 4. Builder — Field picker

`04-builder-field-picker.png`, `04b-…-pro-hover.png`, `04c-…-search.png` · `prototypes/BuilderInsert.dc.html` (importa BuilderFields com `pickerOpen`)

- Popover centralizado de 600 px sobre o canvas, com um scrim leve (`rgba(28,27,25,.08)`).
- **Busca** no topo (autofoco, `esc` fecha).
- **Lista em 2 colunas** agrupada:
  - Basic: Text, Long text, Email, Number, Phone, Date;
  - Choice: Dropdown, Radio, Checkboxes;
  - Layout: Heading, Image, Divider, HTML, Hidden;
  - More fields (PRO): File upload, Calculation, Page break, Payment, Rating, NPS.
- **Preview à direita:** nome, descrição em uma frase, mini amostra. Para Pro: "Included in every paid plan, from Starter" + **See plans**.
- Teclado: setas navegam; ↵ insere abaixo do campo selecionado. Sem resultado: "No field called “x”".

**Dados:** os tipos vêm do `FieldRegistry` (o Pro registra os seus via `fb_register_field_types`). O picker deve ler essa lista do servidor e não manter uma cópia própria no front.

---

## 5. Builder — Preview responsivo

`05-builder-tablet-preview.png`, `05b-builder-mobile-preview.png` · `prototypes/BuilderMobile.dc.html`

- Tablet: folha de 560 px. Mobile: 380 px com todos os campos em largura total e grids de opções em 1 coluna.
- A edição continua funcionando em qualquer largura do preview.

---

## 6. Builder — Style

`06-…-soft-card.png` (padrão), `06b`–`06f` (Minimal, Bold, Outline, Glass, Dark), `06g-…-keep-changes-prompt.png`, `06h-…-all-groups-open.png` · `prototypes/BuilderStyle.dc.html`

**Canvas:** o formulário aparece **dentro de uma página falsa do tema** (barra com o nome do site e links), para mostrar o form no contexto do site.

**Painel**
- **Preset:** grade 3×2 de miniaturas reais (fundo, card, campo, botão) e nome. PRO em Bold, Glass e Dark.
  - Pré-visualizar presets Pro é livre; uma nota explica que publicar exige Starter.
  - Ao trocar de preset com ajustes feitos: aviso inline **Keep my changes / Use preset as is**.
- **Grupos recolhíveis** (fechados mostram um resumo):
  - **Colors:** primária com swatches + hex em mono; Text, Field background e Border como linhas.
  - **Typography:** *Inherit from theme* (padrão) / Custom font; peso do label.
  - **Fields:** estilo Filled / Outline / Underline (amostras visuais), corner radius (slider 0–20), spacing (Compact / Comfortable / Airy), posição do label.
  - **Button:** largura Full / Fit text; estilo Solid / Outline. O texto do botão fica em Settings.
  - **Container:** None / Card / Split (PRO) / Background (PRO).

**Dados:** o painel edita o objeto `style` do schema. O preview aplica as mesmas CSS custom properties que o PHP gera (`--fb-primary`, `--fb-radius`, `--fb-field-bg`…), então dá para usar o mesmo CSS base no preview do admin.

---

## 7. Builder — Settings (do formulário)

`07-…-notifications.png` (padrão), `07b-general`, `07c-confirmation`, `07d-behavior`, `07e-privacy` · `prototypes/BuilderSettings.dc.html`

Layout de duas colunas centralizado (≤1080 px): nav de seções à esquerda e conteúdo à direita, em superfícies com linhas separadas por hairline.

- **General:** nome, texto do botão de envio, modo (Classic / Conversational PRO, em cards visuais), página própria (toggle + URL copiável + noindex).
- **Notifications:**
  - Card "Team alert" com toggle, destinatário e "Send test email".
  - *Send to* aceita chips de e-mail e smart tags (`{admin_email}`).
  - *Reply-to* e *Subject* usam campos como chips accent ("Full name", "Budget").
  - *Message* com `{all_fields}` e `{page_url}`.
  - Abaixo, o upsell tracejado "Add another notification · PRO".
- **Confirmation:** segmented Message / Redirect. A mensagem tem preview lado a lado; o redirect sugere `?ref={entry_id}`.
- **Form behavior:**
  - Honeypot + time trap marcados "Always on" (sem toggle).
  - Rate limit numérico.
  - Challenge None / Turnstile / reCAPTCHA v3 (as chaves ficam nas configurações globais).
  - O que fazer com spam (Keep in Spam / Discard).
  - Save and continue later (PRO).
- **Privacy & retention:** Forever / Delete after N days (com prévia "Next clean-up removes 14 entries…"), guardar IP/UA (off, em hash), checkbox de consentimento ("Add to form").

**Dados:** os campos mapeiam para `settings`, `notifications[]` e `confirmation` no schema. Smart tags na UI aparecem como chips, mas são salvas como texto (`{field:full_name}`).

---

## 8. Entries

`08-entries.png`, `08b-entries-bulk-selection.png` · `prototypes/Entries.dc.html`

- Dentro do wp-admin. O título é um **seletor de formulário** ("Project inquiry ▾"), com a linha "342 entries · 12 unread · last one 18 minutes ago". À direita: busca em qualquer resposta + **Export CSV**.
- **Abas de status:** All · Unread · Starred · Spam · Trash (com contagem).
- **Seleção em massa:** com ao menos uma linha marcada, as abas dão lugar a uma barra escura "N selected · Mark as read · Spam · Move to trash · ×".
- **Tabela:** checkbox · estrela · os primeiros campos do form como colunas · Received. As não lidas aparecem em negrito com ponto accent; a linha aberta tem fundo e um traço escuro à esquerda.
- **Painel de detalhe** ao lado:
  - "Entry #1042", ações (marcar não lida, imprimir, lixeira), nome e e-mail;
  - todas as respostas em `<dl>`;
  - metadados (página de origem, navegador, notificação enviada);
  - notas privadas (PRO).
- Abrir uma entrada marca como lida.

**Dados:**
- Lista: `GET /fb/v1/entries?form_id=&status=&search=&page=`.
- Detalhe e estado: `PATCH /fb/v1/entries/{id}` para `status` e `starred`.
- Ações em massa: `POST /fb/v1/entries/bulk`.
- CSV: `GET /fb/v1/entries/export`.
- As colunas da tabela são os 4–5 primeiros campos com valor; o resto fica no detalhe.

---

## 9. Settings globais

`09-global-settings-spam.png`, `09b-email`, `09c-privacy`, `09d-plan`, `09e-advanced` · `prototypes/GlobalSettings.dc.html`

Dentro do wp-admin. Nav lateral com o título "Settings" e cinco seções, com o botão "Save changes" fixo no fim (ativo só com mudanças).

- **Spam & security:**
  - Três números do mês (bloqueados, % pegos pelo honeypot, mantidos em Spam).
  - Honeypot/time-trap "Always on" e rate limit padrão.
  - Provedor do challenge em cards (None / Turnstile / reCAPTCHA v3), com site key, secret (password) e a confirmação "Keys verified".
  - Toggle para reaproveitar as palavras bloqueadas de Discussion.
- **Email:** From name e From email, "Send test email" e um aviso quando o domínio do remetente difere do site (SPF/DKIM).
- **Privacy:** retenção padrão, IP/UA padrão, link para Tools › Export/Erase Personal Data.
- **Plan & license:** tabela compacta Free / Starter / Pro / Agency, "Compare all features" e "Activate a license key". Sem banner.
- **Advanced:** carregar assets só onde há form, base da URL da página própria, apagar dados ao desinstalar.

**Dados:** `GET/PUT /fb/v1/settings` → opção `fb_settings`. Os números de spam precisam de um contador (novo; não está no SDD).

---

## 10. Conversational builder

`10-conversational-question-split.png`, `10b-welcome`, `10c-question-recall`, `10d-question-media-right`, `10e-media-background`, `10f-ending-redirect` · `prototypes/Conversational.dc.html`

- A toolbar troca "Fields" por **Questions** e o seletor de modo mostra "Conversational".
- **Coluna de telas** (esquerda): grupos Welcome · Questions · N · Endings. Cada item tem um tile (›, número, ✓), o título e um ícone de seta para quem tem jump logic. No fim, "+ Add question".
- **Palco:** preview 16:10 da tela selecionada, com o tema próprio do form:
  - barra de progresso no topo;
  - numeração "4 →";
  - opções com tecla A/B/C;
  - "OK ✓ press Enter ↵";
  - botões ↑↓ no canto.
  - Na linha acima: "Question 4 of 6 · keys A–D" e a dica de teclado.
- **Painel:**
  - Título com **recall** (chip "Name"; digitar `@` insere), descrição, required.
  - Para endings: redirect opcional.
  - **Media:** cinco layouts (None, Above, Left, Right, Behind) com mini diagramas, o arquivo e Replace, e o aviso de que os splits viram "above" no celular.
  - **After this question:** regras "If Budget is $50k+ → go to Ending · Founders will call", depois "Otherwise go to the next question", "+ Add jump rule" e a nota de que só se pula para frente.

**Dados:** `settings.mode = "conversational"`, `welcome`, `endings[]`, `fields[i].media`, `fields[i].logic[]` (SDD › Modo conversacional). Validar ao salvar: nada de `goTo` para trás nem para id inexistente (ver `11-states.png` › Inline validation).

---

## 11. States

`11-states.png` · `prototypes/States.dc.html`

Referência para: builder vazio · feedback de salvamento (Saved / Unsaved / Saving / erro offline com Retry) · skeleton de entradas (sem spinner) · nenhuma entrada (shortcode + link da página própria) · erro ao carregar (causa em linguagem simples + linha técnica `GET … → 403 rest_forbidden` + Try again / Copy details) · validação inline de lógica · modal de upgrade · toasts (Undo, Published).

---

## 12. Drag and drop

`12-drag-and-drop.png` · `prototypes/DragDrop.dc.html` — parâmetros em HANDOFF §5.

Oito estados: hover · arrastando · soltar ao lado (vira ½) · redimensionar pela borda · solto (toast com Undo) · teclado · arrastar do picker · toque com long-press.

---

## 13. Form block no Gutenberg

`13-gutenberg-form-block.png` · `prototypes/Gutenberg.dc.html`

- Aqui vale o **visual padrão do editor do WordPress**. Só o ícone do bloco e o formulário renderizado são nossos.
- **Block toolbar:** ícone · seletor de form ("Project inquiry ▾") · **Edit form ↗** (abre o builder) · mais.
- **Sidebar (Block):** descrição; Form (select); Appearance: *Use the form’s style* / *Match my theme*; Show form title; botão "Open in form builder"; shortcode para uso fora do editor.
- **Estado placeholder** (bloco recém-inserido): "Choose a form" + **Create a form** (abre o fluxo de templates).

**Dados:** bloco `fb/form` com atributos `formId`, `appearance` (`form`|`theme`), `showTitle`. Preview via `ServerSideRender` ou o mesmo renderer de preview do admin.

---

## 14. Pro — Conditional logic

`14-pro-conditional-logic-test.png`, `14b-…-hidden.png`, `14c-…-editing.png` · `prototypes/ProLogic.dc.html`

- Seção "Conditional logic · PRO" do painel aberta, com toggle para ativar.
- Frase de controle: [Show|Hide] this field when [all|any] match.
- **Regras** em cards: campo · operador · valor (selects nativos). Operadores: is, is not, contains, is empty, is not empty (+ gt/lt para números). Some o valor quando o operador não precisa. AND/OR entre as regras.
- **"In plain words":** a regra escrita em frase, para conferência.
- **Modo Test logic** (botão na toolbar):
  - as respostas no canvas ficam clicáveis;
  - cada regra mostra "Matches current answers" ou "Doesn’t match yet";
  - os campos condicionais aparecem ou ficam translúcidos com hachura e o badge "Hidden for these answers".
- **No canvas (fora do teste):** badge "Conditional · N rules" no campo.

**Dados:** `fields[i].conditions = { action, match, rules[] }` (SDD). O servidor reavalia e descarta os campos ocultos.

---

## 15. Pro — Multi-step e campos visuais

`15-pro-multistep-page-break.png` (page break selecionado, progresso numerado), `15b-…-progress-bar.png`, `15c-…-card-options-selected.png` (dots), `15d-…-visitor-step2.png` · `prototypes/ProFields.dc.html`

- **Page break no canvas:** divisória tracejada "⋯ Step 2 · Your work" com prévia dos botões ← Back / Continue.
- **Painel do page break:** título do passo, textos dos botões Next/Back, **Progress indicator** (Bar / Numbered / Dots, com mini previews, valendo para o form todo), validar antes de avançar e a nota de que é ignorado no modo conversacional.
- **Campos visuais mostrados:**
  - radio em **cards** com ícone e preço (o painel tem Display List/Cards, Columns 1/2/3 e um ícone por opção);
  - campo com ícone interno;
  - toggle switch;
  - upload com dropzone e arquivo em progresso;
  - rating de estrelas;
  - NPS 0–10.
- O alternador "All steps / Step 2 preview" na toolbar mostra a visão do visitante.

**Dados:** `type: "page_break"`; `options[].icon|image` com `display: "cards"`; tipos `rating`, `nps`, `file` (SDD › Campos e blocos visuais). O estilo de progresso fica em `settings` (sugestão: `settings.progress = "bar"|"steps"|"dots"`).

---

## 16. Handoff (tokens e componentes)

`16-handoff-tokens-components.png` · `prototypes/Handoff.dc.html` — a mesma informação de `HANDOFF.md` em versão visual.
