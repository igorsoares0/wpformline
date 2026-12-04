# Form Builder Plugin — SDD

Dec 1, 2026 · @igor

## Visão geral

Plugin WordPress de formulários, vendido como produto independente: free no wp.org e Pro via Freemius. O free resolve por completo o formulário de contato; o Pro cobra por recursos que geram dinheiro ou poupam horas.

**Princípios**

- **Schema JSON como fonte única.** O builder edita o JSON, o PHP renderiza a partir dele e o servidor valida com ele.
- **Front leve.** Render server-side em PHP, JS vanilla pequeno (meta: < 15 KB gzip) e nada de React no front.
- **Funciona com cache.** O envio não depende de nonce; o antispam é feito por honeypot, time-trap e rate limit.
- **Dados do usuário são dele.** Entradas e exportação CSV nunca ficam travadas no Pro.
- **UI do admin em inglês.**

**Convenções:** o prefixo `fb_` (tabelas, hooks, opções) e o namespace REST `fb/v1` são provisórios até o nome ser definido. Requisitos mínimos: PHP 7.4+ e WP 6.3+.

**Em aberto:** nome do produto.

## Arquitetura

O admin e o front falam com o núcleo PHP só pela REST API, e o núcleo lê o mesmo schema para renderizar, validar e gravar.

&#91;embedded content: arquitetura · 3 camadas e armazenamento\]

O renderer gera o HTML no servidor; o JS do front só cuida de validação, condicionais, multi-step e envio via `fetch`.

| Camada | Tecnologia |
| --- | --- |
| Builder (admin) | React com `@wordpress/scripts`, `@wordpress/components` e `@dnd-kit` |
| Front | PHP + JS vanilla sem dependências, CSS com custom properties para tema |
| Embed | Bloco Gutenberg (`fb/form`) + shortcode `[fb_form id=""]`; widget Elementor depois |
| Backend | PHP 7.4+, namespaces, autoload PSR-4 via Composer |
| Pro | Mesmo plugin com código `__premium_only` (Freemius) |

**Estrutura de pastas**

```
fb-plugin/
├── fb-plugin.php            bootstrap + init do Freemius
├── includes/
│   ├── Plugin.php
│   ├── Schema/              Schema, Migrator, FieldRegistry
│   ├── Fields/              uma classe por tipo (Text, Email, Select…)
│   ├── Rest/                FormsController, EntriesController, SubmitController
│   ├── Submission/          Handler, Antispam, Validator
│   ├── Render/              FormRenderer, SmartTags
│   ├── Notifications/       Mailer, NotificationRunner
│   ├── Entries/             Repository, CsvExporter
│   ├── Privacy/             Exporter, Eraser, Retention
│   └── Pro/                 __premium_only
├── admin/src/               app React do builder e das entradas
├── blocks/form/             bloco Gutenberg
├── assets/js/form.js        JS do front (modo clássico)
├── assets/js/conversational.js  bundle do modo conversacional (Pro)
├── assets/presets/          JSON dos presets de estilo
├── assets/templates/        JSON + imagens WebP dos templates
├── assets/css/form.css
└── languages/
```

## Schema do formulário

Cada formulário é um documento JSON versionado (`version`), salvo no `post_content` do CPT. Quando o formato mudar, uma função de migração leva versões antigas para a atual na leitura.

```json
{
  "version": 1,
  "settings": { "submitLabel": "Send", "layout": "stacked", "cssClass": "" },
  "fields": [
    { "id": "f_a1", "type": "text", "name": "full_name", "label": "Name",
      "required": true, "width": "1/2", "placeholder": "" },
    { "id": "f_b2", "type": "email", "name": "email", "label": "Email", "required": true, "width": "1/2" },
    { "id": "f_c3", "type": "select", "name": "topic", "label": "Topic",
      "options": [{ "label": "Sales", "value": "sales" }, { "label": "Support", "value": "support" }] },
    { "id": "f_d4", "type": "textarea", "name": "message", "label": "Message",
      "conditions": { "action": "show", "match": "all",
        "rules": [{ "field": "f_c3", "op": "is", "value": "support" }] } }
  ],
  "notifications": [
    { "id": "n1", "enabled": true, "to": "{admin_email}", "replyTo": "{field:email}",
      "subject": "New lead: {field:full_name}", "body": "{all_fields}" }
  ],
  "confirmation": { "type": "message", "message": "Thanks!", "redirectUrl": "" }
}
```

**Regras**

- `id` é imutável e gerado pelo builder; `name` é a chave legível usada em smart tags e exportação, e precisa ser único no formulário.
- Valores de entrada são gravados por `id`, então renomear um campo não quebra entradas antigas.
- `width` aceita `1/1`, `1/2`, `1/3` e `2/3` (layout em colunas).

**Tipos de campo**

| Tipo | Plano | Validação no servidor |
| --- | --- | --- |
| text, textarea | Free | `maxLength`, `minLength`, padrão opcional |
| email | Free | `is_email()` |
| number | Free | `min`, `max`, `step` |
| phone | Free | dígitos e ` +()-  ` |
| select, radio, checkbox | Free | valor precisa estar em `options` |
| date | Free | formato `Y-m-d`, `min`/`max` |
| hidden | Free | aceita smart tags como valor padrão |
| html, divider | Free | sem valor, só layout |
| file | Pro | MIME real, extensão, tamanho, quantidade |
| calculation | Pro | recalculado no servidor, nunca confiado do cliente |
| page\_break | Pro | divide em etapas (multi-step) |
| payment | Pro | valor recalculado no servidor |

**Condicionais (Pro):** operadores `is`, `is_not`, `contains`, `gt`, `lt`, `empty` e `not_empty`, com `match` igual a `all` ou `any`. Campos ocultos por condição são ignorados na validação e não são gravados.

**Smart tags:** `{field:name}`, `{all_fields}`, `{admin_email}`, `{site_name}`, `{page_url}`, `{entry_id}`, `{date}`. São resolvidas por um parser único, que escapa o conteúdo conforme o destino (HTML no e-mail, texto puro no assunto).

## Estilo e templates

A aparência vive no próprio schema, num objeto `style` que o PHP converte em CSS custom properties no wrapper do formulário. O render continua leve, o preview no builder é instantâneo e um template é conteúdo + preset.

```json
"style": {
  "preset": "soft-card",
  "colors": { "primary": "#6C47FF", "text": "#1A1A1A", "fieldBg": "#F7F7F8", "border": "#E4E4E7" },
  "font": { "family": "inherit", "labelWeight": 600 },
  "radius": 12,
  "spacing": "comfortable",
  "fieldStyle": "filled",
  "labelPosition": "top",
  "button": { "width": "full", "style": "solid" },
  "container": { "type": "card", "shadow": "md", "padding": 32,
    "background": { "type": "image", "attachmentId": 123, "url": "", "overlay": 0.4 } }
}
```

```css
.fb-form[data-fb-id="42"] { --fb-primary: #6C47FF; --fb-radius: 12px; --fb-field-bg: #F7F7F8; }
```

**Regras**

- O preset define os valores padrão; o que o usuário muda em `style` sobrescreve o preset. Trocar de preset pergunta se mantém os ajustes.
- `font.family: "inherit"` é o padrão, para o formulário combinar com o tema; fontes externas são opcionais e carregadas só onde há formulário.
- O CSS base usa só variáveis e classes com prefixo `fb-`, com especificidade baixa (`:where()`), para não brigar com o tema.
- Cores do usuário são validadas como hex/rgb no servidor antes de virar CSS.

**Presets:** Minimal, Soft Card, Bold, Outline, Glass, Dark. Cada um é um JSON em `assets/presets/`, registrável pelo filtro `fb_style_presets`.

**Imagens:** toda imagem do formulário (fundo, split, cabeçalho, opções em cartão, bloco de imagem, mídia por pergunta) usa o mesmo objeto, apontando para a biblioteca de mídia do WP:

```json
{ "attachmentId": 123, "url": "", "alt": "", "focalPoint": [0.5, 0.4] }
```

- `attachmentId` é a fonte de verdade; `url` é só fallback para imagens externas.
- O render usa `wp_get_attachment_image()`, o que dá `srcset`, tamanhos responsivos e `loading="lazy"` (exceto a primeira imagem visível).
- `alt` vem do attachment e pode ser sobrescrito no formulário; imagens decorativas (fundo) usam `alt=""`.
- `focalPoint` controla o recorte em fundos e layouts split (`object-position`).
- No builder, a seleção usa o seletor nativo `wp.media`.
- Imagens dos templates são WebP leves empacotadas no plugin e importadas para a biblioteca de mídia quando o template é usado. Sem CDN externo, para evitar chamadas a serviços de terceiros na revisão do wp.org.

**Campos e blocos visuais**

| Item | Plano | Nota |
| --- | --- | --- |
| Cabeçalho (título, subtítulo, logo ou imagem) | Free | bloco sem valor, como `html` |
| Bloco de imagem | Free | tipo `image` sem valor: alinhamento, largura, legenda |
| Radio/checkbox em cartões com ícone ou imagem | Pro | `display: "cards"` nas opções, com `icon` ou `image` por opção |
| Toggle switch | Pro | variação visual do checkbox |
| Rating (estrelas ou emojis) e NPS 0–10 | Pro | tipos `rating` e `nps`, valor numérico |
| Ícone dentro do input | Pro | `icon` no campo, set de ícones SVG embutido |
| Layout split (imagem + formulário) | Pro | `container.type: "split"` com `image` e lado |
| Fundo com imagem e overlay | Pro | `container.background` |
| Estilos de progresso do multi-step | Pro | barra, passos numerados ou pontos |

**Builder:** uma aba **Style** ao lado de **Fields** e **Settings**, com seletor de preset no topo, controles agrupados (Colors, Typography, Fields, Button, Container) e preview ao vivo trocando variáveis CSS.

**Templates:** cada template é um JSON com `fields`, textos, notificações e um preset sugerido, em `assets/templates/`. O seletor de novo formulário mostra miniaturas por categoria (contato, lead, orçamento, pesquisa, inscrição, agendamento), registráveis pelo filtro `fb_form_templates`.

## Modo conversacional (Pro)

O mesmo schema pode ser exibido como formulário clássico ou conversacional, com uma pergunta por tela em tela cheia. A troca é um ajuste, `settings.mode: "classic" | "conversational"`, sem mexer nos dados. No marketing, chamar de "Conversational forms" e nunca usar a marca Typeform.

**Estrutura**

- Uma pergunta por tela, gerada automaticamente a partir de `fields` (o `page_break` é ignorado nesse modo). Blocos sem valor, como `html` e `image`, viram telas informativas com botão Continuar.
- Telas `welcome` (opcional) e `endings` (uma ou mais), com título, texto, mídia e botão. O ending padrão substitui a confirmação do modo clássico; um ending pode ter redirect.
- Numeração das perguntas, barra de progresso e botões para cima e para baixo.

```json
"welcome": { "title": "Let's get started", "text": "", "button": "Start", "media": null },
"endings": [
  { "id": "ending_default", "title": "Thanks!", "text": "" },
  { "id": "ending_sales", "title": "Our team will call you", "redirectUrl": "" }
]
```

**Mídia por pergunta:** qualquer campo aceita um `media` opcional, com imagem (o objeto da seção Estilo e templates) ou vídeo do YouTube/Vimeo via `wp_oembed_get`.

```json
"media": { "type": "image", "image": { "attachmentId": 123, "alt": "" }, "layout": "split-right" }
```

`layout` aceita `above`, `split-left`, `split-right` e `background`. No celular, os layouts split viram `above`.

**Lógica de salto:** além das condicionais de mostrar/ocultar, cada campo pode ter `logic`, avaliada na ordem, que define a próxima tela. Sem regra que case, segue para o próximo campo.

```json
"logic": [
  { "if": { "match": "all", "rules": [{ "field": "f_c3", "op": "is", "value": "sales" }] }, "goTo": "ending_sales" },
  { "if": { "match": "all", "rules": [{ "field": "f_c3", "op": "is", "value": "support" }] }, "goTo": "f_d4" }
]
```

- O servidor refaz o caminho com as respostas recebidas e só valida e grava os campos que fazem parte dele. Campos fora do caminho são descartados.
- O builder valida a lógica ao salvar: nada de `goTo` para um campo anterior (evita loops) nem para um id inexistente.

**Recall:** smart tags `{field:name}` funcionam em títulos, descrições e endings, resolvidas no front em tempo real ("Prazer, {field:full\_name}!"). O texto inserido é sempre escapado.

**Navegação por teclado**

| Tecla | Ação |
| --- | --- |
| Enter | confirma e avança (Shift+Enter quebra linha no textarea) |
| A, B, C… | escolhem opções em select, radio e checkbox |
| 0–10 / 1–5 | escolhem valor no NPS e no rating |
| Shift+Tab ou seta para cima | volta para a pergunta anterior |

**Página própria:** cada formulário ganha um link em tela cheia, `/form/{slug}`, via rewrite rule e template próprio, sem header e rodapé do tema. Fica disponível nos dois modos, com opção de desativar e de `noindex`. Embutir na página (bloco ou shortcode) continua funcionando, com altura fixa ou tela cheia.

**Front-end**

- Bundle separado, `assets/js/conversational.js` (meta: 10–15 KB gzip), carregado só em formulários nesse modo.
- Transições com CSS (`transform` + `opacity`), respeitando `prefers-reduced-motion`.
- Sem JS, o formulário cai para o modo clássico.

**Acessibilidade**

- O foco vai para o título da pergunta a cada troca de tela.
- Uma região `aria-live="polite"` anuncia "Pergunta 3 de 8" e os erros de validação.
- Todos os atalhos têm botões equivalentes, e as opções mostram a letra do atalho na tela.

## Modelo de dados

Formulários ficam num CPT; entradas ficam em tabelas próprias, criadas com `dbDelta()` e versionadas pela opção `fb_db_version`.

**CPT `fb_form`**: `public => false`, `show_ui => false` (a UI é o app React), com suporte a `revisions`. O schema vai no `post_content` (JSON) e o título é o nome do formulário. Status `publish` significa ativo e `draft` significa desativado.

**Tabela `{prefix}fb_entries`**

| Coluna | Tipo | Nota |
| --- | --- | --- |
| id | BIGINT UNSIGNED PK | auto increment |
| form\_id | BIGINT UNSIGNED | índice |
| status | VARCHAR(20) | `new`, `read`, `spam`, `trash`; índice composto com form\_id |
| starred | TINYINT(1) |  |
| user\_id | BIGINT UNSIGNED NULL | se logado |
| ip\_hash | CHAR(64) NULL | hash com salt, não o IP puro (privacidade) |
| user\_agent | VARCHAR(255) NULL |  |
| source\_url | VARCHAR(2083) | página do envio |
| schema\_version | INT | revisão do formulário usada no envio |
| created\_at | DATETIME (UTC) | índice |
| updated\_at | DATETIME (UTC) |  |

**Tabela `{prefix}fb_entry_values`**

| Coluna | Tipo | Nota |
| --- | --- | --- |
| id | BIGINT UNSIGNED PK |  |
| entry\_id | BIGINT UNSIGNED | índice |
| field\_id | VARCHAR(32) | o `id` do campo no schema |
| value | LONGTEXT | arrays em JSON |

Indexar `(field_id, value(100))` permite busca e filtro por campo na tela de entradas. Uma linha por campo, em vez de um JSON único, mantém filtro e exportação baratos sem depender de funções JSON do MySQL.

**Tabela `{prefix}fb_entry_notes` (Pro):** `id`, `entry_id`, `user_id`, `note`, `created_at`.

**Arquivos (Pro):** gravados em `wp-content/uploads/fb-uploads/{ano}/{mês}/`, com nome aleatório e `.htaccess` + `index.php` bloqueando acesso direto. O download passa por um endpoint autenticado, e o valor do campo guarda o caminho relativo e o nome original.

**Opções:** `fb_settings` (antispam, retenção, chaves do Turnstile/reCAPTCHA, remetente padrão) e `fb_db_version`.

## Endpoints REST e fluxo de envio

O único endpoint público é o de envio; todo o resto exige `manage_options` (ou a capability própria `fb_manage_forms`, mapeada para administradores).

| Método | Rota | Acesso | Uso |
| --- | --- | --- | --- |
| POST | `/fb/v1/submit/{form_id}` | público | envio do formulário |
| GET | `/fb/v1/forms` | admin | lista |
| POST | `/fb/v1/forms` | admin | criar |
| GET / PUT / DELETE | `/fb/v1/forms/{id}` | admin | ler, salvar schema, excluir |
| POST | `/fb/v1/forms/{id}/duplicate` | admin | duplicar |
| GET | `/fb/v1/entries?form_id=&status=&search=&page=` | admin | lista paginada |
| GET / PATCH / DELETE | `/fb/v1/entries/{id}` | admin | ver, mudar status/estrela, excluir |
| POST | `/fb/v1/entries/bulk` | admin | ações em massa |
| GET | `/fb/v1/entries/export?form_id=` | admin | CSV em streaming |
| GET | `/fb/v1/files/{entry_id}/{field_id}` | admin | download de arquivo (Pro) |
| GET / PUT | `/fb/v1/settings` | admin | configurações globais |

**Fluxo de envio**

1. O JS intercepta o submit, valida no cliente e envia um `FormData` via `fetch`. Sem JS, o `<form>` faz POST normal para o mesmo endpoint com `_fb_nojs=1`, que responde com redirect.
2. O servidor carrega o schema publicado. Formulário inexistente ou em `draft` retorna 404.
3. Antispam: honeypot preenchido, envio em menos de 3 s (timestamp assinado com HMAC no HTML) ou rate limit estourado (5 envios/min por IP via transient) retornam sucesso falso e a entrada é descartada ou marcada como `spam`, conforme a configuração.
4. Captcha opcional: verifica o token do Turnstile ou reCAPTCHA no servidor.
5. Avalia as condicionais e descarta campos ocultos.
6. Sanitiza e valida cada campo pelo tipo. Erros retornam 422 com `{ "errors": { "<field_id>": "mensagem" } }`.
7. Filtro `fb_validate_submission` para validações extras.
8. Grava entrada e valores numa transação.
9. Dispara `fb_entry_created` e envia as notificações. O envio de e-mail e webhooks roda após a resposta (`fastcgi_finish_request` quando disponível, ou Action Scheduler no Pro) para não atrasar o usuário.
10. Responde 200 com a confirmação: `{ "type": "message", "html": "…" }` ou `{ "type": "redirect", "url": "…" }`.

**Por que sem nonce no envio:** páginas em cache servem o mesmo nonce por horas e ele expira, gerando falhas silenciosas. O endpoint público não altera nada privilegiado, então a proteção certa é antispam e rate limit, não CSRF.

## Segurança, antispam e privacidade

Todo o antispam e toda a segurança ficam no free: spam passando vira review negativa.

**Entrada de dados**

- Sanitização por tipo (`sanitize_text_field`, `sanitize_textarea_field`, `sanitize_email`, números com cast) e validação contra o schema do servidor, nunca contra o que o cliente envia.
- Saída sempre escapada no contexto certo (`esc_html`, `esc_attr`, `esc_url`); o campo `html` passa por `wp_kses_post` ao salvar o schema.
- Admin protegido por capability e pelo nonce `wp_rest` (o admin não sofre com cache).
- Exportação CSV neutraliza fórmulas: valores que começam com `=`, `+`, `-` ou `@` recebem um apóstrofo na frente (CSV injection).

**Antispam (camadas, todas no free)**

- Honeypot com nome de campo aleatório por formulário, escondido via CSS e não por `type=hidden`.
- Time-trap: timestamp assinado com HMAC, envio em menos de 3 s é rejeitado.
- Rate limit por IP (padrão 5/min, configurável).
- Cloudflare Turnstile ou reCAPTCHA v3 opcionais, com as chaves nas configurações.
- Lista de palavras bloqueadas opcional (usa a lista de comentários do WP).

**Uploads (Pro)**

- Checagem do MIME real com `wp_check_filetype_and_ext` e whitelist de extensões por campo; executáveis e `.php*` bloqueados sempre.
- Limite de tamanho e quantidade por campo, além do limite do PHP.
- Pasta protegida e download só via endpoint autenticado.

**Privacidade (LGPD/GDPR)**

- Integração com `wp_privacy_personal_data_exporters` e `wp_privacy_personal_data_erasers`, localizando entradas pelo e-mail.
- Retenção automática configurável por formulário (ex.: apagar após 90 dias) via WP-Cron diário.
- Opção de não gravar IP e user agent.
- Campo de consentimento (checkbox obrigatório com texto e link da política).

## Hooks e filtros públicos

O Pro deve ser construído sobre os mesmos hooks públicos do free. Se o Pro consegue, um dev terceiro também consegue, e isso força uma API estável.

| Hook | Tipo | Argumentos | Uso |
| --- | --- | --- | --- |
| `fb_register_field_types` | action | `$registry` | registrar tipos de campo (o Pro registra file, calculation etc.) |
| `fb_form_schema` | filter | `$schema, $form_id` | alterar o schema antes do render e da validação |
| `fb_render_field_{type}` | filter | `$html, $field, $form` | customizar o HTML de um tipo |
| `fb_validate_submission` | filter | `$errors, $values, $form` | validações extras |
| `fb_is_spam` | filter | `$is_spam, $values, $form` | integrações de antispam (Akismet, por exemplo) |
| `fb_before_save_entry` | filter | `$values, $form` | transformar valores antes de gravar |
| `fb_entry_created` | action | `$entry_id, $values, $form` | integrações, webhooks, CRM |
| `fb_notification_args` | filter | `$args, $notification, $entry` | alterar e-mail antes do `wp_mail` |
| `fb_confirmation` | filter | `$confirmation, $entry, $form` | confirmação dinâmica |
| `fb_smart_tags` | filter | `$tags` | registrar smart tags novas |
| `fb_export_row` | filter | `$row, $entry` | colunas extras no CSV |
| `fb_admin_menu_items` | filter | `$items` | o Pro adiciona telas ao app admin |

No front, o JS emite os eventos DOM `fb:submit`, `fb:success`, `fb:error` e `fb:step` no elemento `<form>`, para integração com analytics (GA4, Meta Pixel) sem código do plugin.

## Free vs Pro e planos Freemius

O free resolve o formulário de contato por completo; o Pro cobra por capacidade (o que gera dinheiro ou poupa horas), nunca por quantidade.

**Regras de divisão**

- Antispam e segurança sempre no free.
- Entradas e exportação CSV sempre no free: são dados do usuário.
- Sem limites de quantidade (formulários, entradas): contraria as regras do wp.org contra trialware e gera ressentimento.
- O gatilho de upgrade é "preciso fazer X", não "bati no limite".

| Recurso | Free | Starter | Pro | Agency |
| --- | --- | --- | --- | --- |
| Builder drag & drop, campos básicos, colunas | ✓ | ✓ | ✓ | ✓ |
| Formulários e entradas ilimitados | ✓ | ✓ | ✓ | ✓ |
| 1 notificação por formulário, smart tags | ✓ | ✓ | ✓ | ✓ |
| Confirmação (mensagem ou redirect) | ✓ | ✓ | ✓ | ✓ |
| Entradas + exportação CSV | ✓ | ✓ | ✓ | ✓ |
| Antispam completo, Turnstile/reCAPTCHA | ✓ | ✓ | ✓ | ✓ |
| Bloco Gutenberg + shortcode | ✓ | ✓ | ✓ | ✓ |
| Página própria do formulário (`/form/{slug}`) | ✓ | ✓ | ✓ | ✓ |
| Privacidade (retenção, export, apagamento) | ✓ | ✓ | ✓ | ✓ |
| Templates básicos (contato, newsletter, feedback) | ✓ | ✓ | ✓ | ✓ |
| 2–3 presets de estilo + cor primária, raio, herdar do tema | ✓ | ✓ | ✓ | ✓ |
| Bloco de cabeçalho e bloco de imagem | ✓ | ✓ | ✓ | ✓ |
| Lógica condicional |  | ✓ | ✓ | ✓ |
| Multi-step com estilos de progresso |  | ✓ | ✓ | ✓ |
| Upload de arquivos |  | ✓ | ✓ | ✓ |
| Múltiplas notificações e notificações condicionais |  | ✓ | ✓ | ✓ |
| Todos os presets + editor de estilo completo |  | ✓ | ✓ | ✓ |
| Campos visuais (cartões, toggle, rating, NPS, ícones) |  | ✓ | ✓ | ✓ |
| Layout split e fundo com imagem |  | ✓ | ✓ | ✓ |
| Biblioteca completa de templates |  | ✓ | ✓ | ✓ |
| Entradas avançadas (editar, notas, filtros) |  | ✓ | ✓ | ✓ |
| Modo conversacional (welcome, endings, teclado, recall) |  |  | ✓ | ✓ |
| Lógica de salto e múltiplos endings |  |  | ✓ | ✓ |
| Imagem ou vídeo por pergunta |  |  | ✓ | ✓ |
| Campos calculados |  |  | ✓ | ✓ |
| Pagamentos Stripe |  |  | ✓ | ✓ |
| Webhooks e integrações (Mailchimp, Sheets, Zapier/Make) |  |  | ✓ | ✓ |
| Salvar e continuar depois |  |  | ✓ | ✓ |
| White label |  |  |  | ✓ |
| Suporte prioritário |  |  |  | ✓ |
| Sites | — | 1 | 5 | Ilimitados |

**Implementação no Freemius**

- Código Pro marcado com `__premium_only` (arquivos e métodos), para o build do wp.org sair limpo.
- Checagem por plano com `fb_fs()->can_use_premium_code__premium_only()` e `fb_fs()->is_plan('pro')`.
- Upsell discreto no admin: campos Pro aparecem no painel com cadeado e abrem um modal de upgrade, sem banners nem notices insistentes.
- O Pro funciona como add-on sobre o free (o free continua ativo), registrando recursos pelos hooks da seção anterior.

**Em aberto:** preços dos planos e se haverá licença vitalícia (lifetime) no lançamento.

## Roadmap por fases

O free vai para o wp.org ao fim da fase 3; o Pro entra depois, um recurso por vez, começando pelos mais pedidos.

1. **Fundação:** CPT, tabelas, schema v1, registro de tipos de campo, render PHP, endpoint de envio com antispam. Formulários montados direto no JSON. *Pronto quando:* um formulário de contato funciona de ponta a ponta numa página com cache ativo.
2. **Builder:** app React no admin com arrastar e soltar, painel de propriedades, preview e salvamento via REST. *Pronto quando:* dá para criar o formulário da fase 1 sem tocar no JSON.
3. **Lançamento do free:** notificações, confirmações, tela de entradas, CSV, privacidade, bloco Gutenberg, templates básicos, 2–3 presets de estilo e a aba Style, blocos de cabeçalho e imagem, página própria do formulário, configurações. *Pronto quando:* passa no Plugin Check e na revisão do wp.org.
4. **Pro, primeira leva:** integração Freemius, lógica condicional, multi-step, upload de arquivos, múltiplas notificações, editor de estilo completo, campos visuais e layout split.
5. **Pro, segunda leva:** campos calculados, Stripe, webhooks, integrações (Mailchimp, Google Sheets), modo conversacional com lógica de salto e mídia por pergunta.
6. **Depois:** salvar e continuar, white label, widget do Elementor, biblioteca completa de templates.
