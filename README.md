# Static Editorial Team — OJS plugin

[![OJS](https://img.shields.io/badge/OJS-3.5-brightgreen)](https://pkp.sfu.ca/ojs/)
[![Version](https://img.shields.io/badge/version-5.0.1.0-blue)](version.xml)
[![License](https://img.shields.io/badge/license-GPL--3.0-lightgrey)](LICENSE)

**⬇️ Install package:** [OJS / OMP 3.5](https://github.com/OJSBR/staticEditorialTeam/releases/download/5.0.1.0/staticEditorialTeam-5.0.1.0.tar.gz) — or browse all [Releases](../../releases).

A generic plugin for **Open Journal Systems (OJS)** that brings back the **static Editorial
Team page** of earlier OJS versions: the page shows the free text configured in the journal
settings instead of the dynamic listing OJS 3.5 builds from user roles — **without patching
OJS core**.

> **Developed and maintained by [OJSBR](https://ojsbr.com).** See the
> [Credits & authorship](#credits--authorship) section below.

## Compatibility & branches

| Application | Branch | Plugin release |
|-------------|--------|----------------|
| OJS 3.5.x and OMP 3.5.x | [`stable-3_5_0`](../../tree/stable-3_5_0) *(default)* | 5.0.1.0 |

> Since 1.0.2.0 the same package serves OJS and OMP. The former `staticEditorialTeamOmp`
> repository is archived; its releases stay available there.

## The problem

Up to OJS 3.4, the *Editorial Team* page displayed a rich-text field edited in
**Settings → Journal → Masthead** (`editorialTeam`).

OJS 3.5 replaced that page with a **dynamic** one, assembled from the users and roles flagged
for the masthead. The free-text field was renamed to `editorialHistory` ("Editorial History")
by the `I9937_EditorialTeamToEditorialHistory` migration, and now only shows at the bottom of
the new *Editorial History* page.

## What it does

With the plugin enabled, the **Editorial Team** page (`/about/editorialMasthead` — same URL and
same navigation menu item as stock 3.5) shows the journal's **free text** again, instead of the
dynamic user listing. The content keeps being edited in the very same place,
**Settings → Journal → Editorial Team**; the plugin renames that field's label back to
"Editorial Team" and adjusts its description, so it is clear where the text is published.

## Installation

1. Download the release (or clone the branch).
2. Install via **Settings → Website → Plugins → Upload A New Plugin**, or extract the folder
   into `plugins/generic/` so you get `plugins/generic/staticEditorialTeam/`.
3. Enable **Static Editorial Team** under the *Generic* plugins list.

## Configuration

Open the plugin settings. Every option is per journal:

| Option | Default | Effect |
| --- | --- | --- |
| Static content only | ✔ | Behaviour of earlier versions: only the journal's text. |
| Static content, then the dynamic list | — | Text first, automatic user listing below it. |
| Dynamic list, then the static content | — | Automatic listing first, text below it. |
| Display last year's peer reviewers | ✖ | Keeps the OJS 3.5 reviewers section. |
| Display the link to Editorial History | ✖ | Keeps the paragraph linking to `/about/editorialHistory`. |
| Do not repeat the content on the Editorial History page | ✔ | Avoids the same text on both pages. |
| Rename the field in the journal settings | ✔ | Shows the field as "Editorial Team" in the admin form. |

## How it works (technical)

- **The page stays the theme's.** Classic, Health Sciences, Bootstrap 3, Pragma and Immersion have
  their own Editorial Team and Editorial History pages, with their own layout; the default theme and
  its children use the core ones. Since 5.0.1.0 the plugin no longer puts a page of its own in their
  place: a `TemplateManager::display` hook changes what the theme's page prints, so the text lands
  inside the theme's content column, with the theme's title and without breadcrumbs the theme does
  not use. Up to 5.0.0.0 the plugin showed its own copy of the core page, which looked out of place
  in those themes ([#1](https://github.com/OJSBR/staticEditorialTeam/issues/1)).
- On the Editorial Team page the hook adds one role to the listing the page receives (first, last,
  or alone in the static-only mode), and an output filter puts the journal text where the theme
  printed that role. The history link and the reviewers are taken out of the output when the journal
  does not want them; with every option on, the page is the theme's own page plus the text. On the
  Editorial History page the filter takes out the journal text, as stored, when asked.
- The journal text is purified with the HTMLPurifier OJS ships, allowing the site's `allowed_html`
  plus headings (h1–h6, with colour and alignment), rules, quotes and tables (since 1.0.4.0: a board
  pasted from Word no longer turns into one paragraph per cell), so the journal's sections keep
  their formatting while scripts and event handlers stay out. Up to 1.0.2.0 it went through
  `strip_unsafe_html`, which removed the headings.
- A test checks that the core templates of the installed OJS still print the roles, the history
  link, the reviewers and the history text the way the plugin expects, so a change in a new OJS
  release shows up.
- The settings field is relabelled through the `Form::config::after` hook on the `masthead` form,
  which is narrower than overriding the locale key globally.
- Nothing is written to the database: the content is the context setting OJS already stores.

## Tests

- **PHPUnit** (`tests/*Test.php`, on `PKP\tests\PKPTestCase`): the classes against the installed
  PKP, the plugin found by PKP's plugin registry, settings falling back to safe defaults, the
  page of the theme kept and the text put before or after its listing (or alone, without the
  history link and the reviewers), whatever tags the theme gives the roles, the text taken out of
  the Editorial History page only when asked, other pages left alone, only the text field of the
  masthead form relabelled, the core templates still printing what the plugin relies on, the
  journal text filtered as HTML, the templates and the 38 translations. From the OJS root:

  ```bash
  lib/pkp/lib/vendor/bin/phpunit --configuration lib/pkp/tests/phpunit.xml --no-coverage "$PWD/plugins/generic/staticEditorialTeam/tests"
  ```

- **Cypress** (`cypress/tests/functional/StaticEditorialTeam.cy.js`, run by
  [pkp-github-actions](https://github.com/pkp/pkp-github-actions) on every push): enables the
  plugin, sets the journal text (with a script that must not run) and, through the settings
  form, checks the static-only page, the text kept off the Editorial History page, and the text
  after the listing with the history link. The journal text and the settings are put back after
  the run. Each check fails with the part it covers removed.
- Verified on OJS 3.5.0.3 and OMP 3.5.0.5, the same package on both. 5.0.1.0 was also checked on
  OJS 3.5.0.6 with the default theme and the PKP themes Classic, Health Sciences, Bootstrap 3, Pragma
  and Immersion, in the three modes: with every option on, the page is the theme's own plus the text.

Tests are kept in the repository and are not part of the release package.

## Credits & authorship

- **Developed and maintained by** [OJSBR](https://ojsbr.com) — original plugin.
- Distributed under the **GNU GPL v3**.

## AI use

Generative AI (Claude, by Anthropic) was used to write and run tests, improve the code and bring
it in line with PKP standards. Every change is reviewed and tested by OJSBR, which is responsible
for the published releases.

## Contributing

Issues and pull requests are welcome. Please target the branch matching the OJS version you
are working against. See [`CONTRIBUTING.md`](CONTRIBUTING.md).

## License

Distributed under the **GNU GPL v3**. See [`LICENSE`](LICENSE) and `docs/COPYING`.

---

## 🇧🇷 Português

Plugin genérico para o **Open Journal Systems (OJS)** que restabelece a **página estática de
Equipe Editorial** das versões anteriores: a página volta a exibir o texto livre configurado nas
definições da revista, no lugar da lista dinâmica que o OJS 3.5 monta a partir dos papéis de
usuário — **sem alterar o núcleo do OJS**.

> **Desenvolvido e mantido pela [OJSBR](https://ojsbr.com).** Veja a seção
> [Créditos e autoria](#créditos-e-autoria) abaixo.

### Compatibilidade e branches

| Versão do OJS | Branch | Release do plugin |
|---------------|--------|-------------------|
| OJS 3.5.x     | `stable-3_5_0` *(padrão)* | 5.0.1.0 |

### O problema

Até o OJS 3.4, a página *Equipe Editorial* exibia um texto livre editado em
**Configurações → Revista → Equipe Editorial** (campo `editorialTeam`).

No OJS 3.5 essa página passou a ser **dinâmica**, montada automaticamente a partir dos usuários
e papéis marcados para o expediente. O campo de texto livre foi renomeado para
`editorialHistory` ("Histórico Editorial") pela migração `I9937_EditorialTeamToEditorialHistory`
e passou a aparecer apenas no rodapé da nova página *Histórico Editorial*.

### O que faz

Com o plugin ativado, a página **Equipe Editorial** (`/about/editorialMasthead`, o mesmo endereço
e o mesmo item de menu do 3.5) volta a exibir o **texto livre da revista** no lugar da lista
dinâmica. O conteúdo continua sendo editado no mesmo lugar de sempre,
**Configurações → Revista → Equipe Editorial** — o plugin devolve a esse campo o rótulo "Equipe
Editorial" e ajusta a descrição, para não haver dúvida sobre onde o texto aparece.

### Instalação

Instale em **Configurações → Website → Plugins → Enviar um novo plugin**, ou extraia a pasta em
`plugins/generic/` (ficando `plugins/generic/staticEditorialTeam/`). Depois ative a **Equipe
Editorial Estática** na lista de plugins *Genéricos*.

### Configuração

Nas configurações do plugin, por revista:

| Opção | Padrão | Efeito |
| --- | --- | --- |
| Somente o conteúdo estático | ✔ | Comportamento das versões anteriores: só o texto da revista. |
| Estático e, abaixo, a lista dinâmica | — | Texto da revista e a lista automática de usuários. |
| Lista dinâmica e, abaixo, o estático | — | Lista automática e, abaixo, o texto da revista. |
| Exibir pareceristas do ano anterior | ✖ | Mantém a seção de pareceristas do OJS 3.5. |
| Exibir o link para o Histórico Editorial | ✖ | Mantém o parágrafo com link para `/about/editorialHistory`. |
| Não repetir o conteúdo no Histórico Editorial | ✔ | Evita o mesmo texto nas duas páginas. |
| Renomear o campo nas configurações da revista | ✔ | Exibe o campo como "Equipe Editorial" no painel. |

### Como funciona (técnico)

- **A página continua sendo a do tema.** Classic, Health Sciences, Bootstrap 3, Pragma e Immersion
  têm páginas próprias de Equipe Editorial e Histórico Editorial, com o layout deles; o tema padrão
  e os filhos dele usam as do núcleo. Desde a 5.0.1.0 o plugin não põe mais uma página sua no lugar:
  um hook `TemplateManager::display` muda o que a página do tema imprime, e o texto cai dentro da
  coluna de conteúdo do tema, com o título do tema e sem trilha de navegação onde o tema não usa.
  Até a 5.0.0.0 o plugin mostrava a própria cópia da página do núcleo, que ficava destoando nesses
  temas ([#1](https://github.com/OJSBR/staticEditorialTeam/issues/1)).
- Na Equipe Editorial o hook acrescenta um papel à lista que a página recebe (primeiro, último ou
  sozinho no modo só texto), e um filtro de saída põe o texto da revista onde o tema imprimiu esse
  papel. O link do histórico e os pareceristas saem da saída quando a revista não os quer; com tudo
  ligado, a página é a do próprio tema mais o texto. No Histórico Editorial o filtro tira o texto
  da revista, como gravado, quando pedido.
- O texto da revista passa pelo HTMLPurifier do OJS: o `allowed_html` do site mais títulos (h1 a h6,
  com cor e alinhamento), linhas, citações e tabelas (desde a 1.0.4.0; antes, uma tabela colada do
  Word virava um parágrafo por célula).
- Um teste confere que os templates do núcleo do OJS instalado continuam imprimindo papéis, link do
  histórico, pareceristas e texto do histórico como o plugin espera.
- O rótulo do campo é ajustado pelo hook `Form::config::after` no formulário `masthead` — mais
  preciso do que sobrescrever a chave de tradução globalmente.
- Nada é gravado no banco: o conteúdo é a configuração de contexto que o OJS já armazena.

### Idiomas

Interface do plugin traduzida em **português (Brasil), inglês, espanhol, francês, italiano e
alemão**.

### Testes

PHPUnit em `tests/` (sobre `PKP\tests\PKPTestCase`) e Cypress em `cypress/tests/functional/`
(rodado pelo [pkp-github-actions](https://github.com/pkp/pkp-github-actions) a cada push), com o
comando da seção em inglês. A suíte cobre as classes contra o PKP instalado, o plugin encontrado
pelo registro de plugins, os padrões das configurações, a página do tema mantida com o texto antes
ou depois da lista (ou sozinho, sem link do histórico e sem pareceristas), quaisquer que sejam as
tags que o tema dá aos papéis, o texto tirado do Histórico Editorial só quando pedido, as outras
páginas intactas, só o campo de texto do formulário renomeado, os templates do núcleo ainda
imprimindo o que o plugin usa, o texto filtrado como HTML, os templates e as 38 traduções. O Cypress liga o plugin, grava o texto da revista (com um script que não pode rodar)
e confere a página só com o texto, o texto fora do Histórico Editorial e o texto depois da lista com
o link do histórico; texto e configurações voltam ao que eram no fim. Verificado no OJS 3.5.0.3 e no OMP 3.5.0.5, com o mesmo pacote; a 5.0.1.0 também no OJS 3.5.0.6 com o tema padrão e os temas Classic, Health Sciences, Bootstrap 3, Pragma e Immersion da PKP, nos três modos.

Os testes ficam no repositório e não fazem parte do pacote da release.

### Créditos e autoria

- **Desenvolvido e mantido pela** [OJSBR](https://ojsbr.com) — plugin autoral.
- Distribuído sob a **GNU GPL v3**.

### Uso de IA

Foi usada IA generativa (Claude, da Anthropic) para escrever e rodar testes, melhorar o código e
alinhá-lo aos padrões da PKP. Toda mudança é revisada e testada pela OJSBR, que responde pelas
releases publicadas.

### Licença

Distribuído sob a **GNU GPL v3**. Veja [`LICENSE`](LICENSE) e `docs/COPYING`.
