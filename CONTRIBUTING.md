# Como contribuir · Contributing

🇵🇹 Português primeiro · 🇬🇧 [English below](#english)

Obrigado por quereres ajudar! Este projeto é uma plataforma de ensino a distância leve, pensada para funcionar bem no telemóvel e com pouca rede. Todo o tipo de ajuda conta: código, traduções, legendas, cursos, testes em telemóveis antigos e relatórios de erros.

## Antes de começar

- **Erros e ideias** → abre uma *issue*. Para mudanças grandes (nova dependência, mudança na base de dados ou um novo módulo), abre primeiro a *issue* e espera por uma resposta antes de programar.
- **Falhas de segurança** → **não** abras uma *issue* pública. Segue a [política de segurança](SECURITY.md).
- **Conduta** → todos os espaços do projeto seguem o [Código de Conduta](CODE_OF_CONDUCT.md).
- **CLA** → na primeira vez que abrires um *pull request*, assinas o [Acordo de Licença de Contribuidor](CLA.md) com um comentário. Continuas dono do teu trabalho. O acordo permite ao projeto oferecer também uma licença comercial, o que ajuda a mantê-lo vivo. Em troca, a tua contribuição fica sempre disponível em código aberto.

## Preparar o ambiente

1. Instala o [XAMPP](https://www.apachefriends.org/) com PHP 8.2 ou mais recente e as extensões `pdo_mysql`, `intl` e `sodium`.
2. Copia o projeto para `htdocs/` (por exemplo `htdocs/splearn`).
3. Copia `.env.example` para `.env` e muda `SP_ENV` para `development` (senão o site fica bloqueado enquanto existir a pasta `install/`).
4. Arranca o Apache e o MySQL e cria a base de dados com contas de teste:
   ```bash
   php database/install.php --demo
   ```
5. Abre `http://localhost/splearn/` e entra com `aluno@demo.local`, `formador@demo.local` ou `admin@demo.local`. A palavra-passe é `demo-1234`.

Para outro utilizador ou outra palavra-passe do MySQL, muda `SP_DB_USER` e `SP_DB_PASS` no `.env` (este ficheiro não vai para o git).

## Onde fica cada coisa

| Pasta | O que tem |
|---|---|
| `config/` | aplicação, menus, papéis e permissões, base de dados, licença |
| `lang/` | textos da interface (`pt.json`, `en.json`) |
| `includes/` | núcleo: layout, autenticação, progresso, plugins, *hooks* |
| `includes/partials/` | partes do layout (barra de topo, menu, …) |
| `pages/` | páginas; cada uma chama `render_page()` |
| `api/` | pontos JSON usados pelo JavaScript |
| `courses/` | cursos: um `course.json` por pasta ([docs/COURSES.md](docs/COURSES.md)) |
| `themes/` | temas visuais ([docs/THEMES.md](docs/THEMES.md)) |
| `plugins/` | módulos opcionais ([docs/PLUGINS.md](docs/PLUGINS.md)) |
| `tools/` | verificações e comandos (`check.php`, `smoke.php`, `courses.php`, …) |
| `install/` | instalador web; apaga-se no servidor depois de instalar |
| `database/migrations/` | alterações à base de dados, por ordem |
| `assets/` | CSS, JS, imagens |

## Regras

**Código e línguas**
- Código, nomes de ficheiros, variáveis e chaves de tradução são em **inglês**. Os textos visíveis vão para `lang/*.json` e nunca ficam escritos diretamente nas páginas.
- `lang/pt.json` e `lang/en.json` têm de ter **as mesmas chaves** e os mesmos marcadores (`:name`, `:n`). Se acrescentares uma chave, acrescenta-a nos dois.
- Nada de bibliotecas novas sem uma *issue* aprovada. O objetivo é continuar leve.

**Interface**
- **Telemóvel primeiro**: testa a 360 px de largura e só depois no ecrã grande. Alvos de toque com pelo menos 44 px.
- **Acessibilidade**: `label` em todos os campos, `aria-label` em botões só com ícone, foco visível e contraste suficiente nos dois temas.
- Cantos iguais aos do SP.edu: `--r` (painéis), `--r-ctl` (botões, campos, menus) e `--r-sm` (itens pequenos).
- A barra de topo tem até 6 páginas fixas (`'fixed' => true` em `config/menus.php`). As outras ficam no menu hambúrguer e só aparecem na barra enquanto estão abertas.
- Usa as variáveis de cor (`--primary`, `--line`, …), nunca cores fixas, para que os temas claro e escuro continuem a funcionar.

**Segurança** (obrigatório)
- SQL só com *prepared statements* (`db()->prepare(...)->execute([...])`).
- Tudo o que vai para HTML passa por `e()`. No JavaScript, usa `textContent`, nunca `innerHTML` com dados.
- Todo o formulário e todo o pedido que muda dados levam CSRF (`csrf_field()` e `csrf_valid()`).
- As permissões são verificadas pela permissão, nunca pelo papel: `can('reports.view')` e `'permission' => ...` em `render_page()`. Esconder o menu não chega.
- Nunca guardes segredos no repositório.

**Base de dados**
- Uma mudança = um ficheiro novo em `database/migrations/` (`004_descricao.sql`). Nunca edites uma migração já publicada.

## Verificar antes de enviar

```bash
php tools/check.php                              # sintaxe PHP, traduções, plugin.json
php tools/smoke.php http://localhost/splearn    # entrada, papéis, CSRF, API (precisa de install.php --demo)
```
O GitHub corre os mesmos testes em cada *pull request* (`.github/workflows/ci.yml`), em PHP 8.2, 8.4 e 8.5 com MariaDB. Depois testa à mão no telemóvel (ou no modo telemóvel do navegador), nos dois temas e nas duas línguas.

## Pull requests

1. Cria um ramo a partir de `main`: `feat/notas-exportar`, `fix/player-ios`, …
2. Faz *commits* pequenos, com mensagens claras (de preferência em inglês: `Add note export to lessons page`).
3. Preenche a descrição: o quê, porquê, como testaste e capturas de ecrã se mexeste na interface.
4. Assina o CLA quando o robô pedir:
   ```
   I have read the CLA Document and I hereby sign the CLA
   ```
5. Alguém da equipa revê. Pedidos de alteração são normais e não têm nada de pessoal.

---

<a id="english"></a>
# Contributing (English)

Thank you for helping! This project is a lightweight e-learning platform built to work well on phones and slow networks. Code, translations, captions, courses, testing on old phones and bug reports all help.

## Before you start

- **Bugs and ideas** → open an issue. For large changes (a new dependency, a database change, a new module) open the issue first and wait for a reply before coding.
- **Security problems** → do **not** open a public issue. Follow the [security policy](SECURITY.md).
- **Conduct** → every project space follows the [Code of Conduct](CODE_OF_CONDUCT.md).
- **CLA** → on your first pull request you sign the [Contributor License Agreement](CLA.md) with a comment. You keep ownership of your work. The agreement lets the project also offer a commercial license, which helps keep it alive. In return, your contribution always stays available as open source.

## Setup

1. Install [XAMPP](https://www.apachefriends.org/) with PHP 8.2+ and the `pdo_mysql`, `intl` and `sodium` extensions.
2. Copy the project into `htdocs/` (e.g. `htdocs/splearn`).
3. Copy `.env.example` to `.env` and set `SP_ENV=development` (otherwise the site is blocked while `install/` exists).
4. Start Apache and MySQL, then create the database with test accounts: `php database/install.php --demo`.
5. Open `http://localhost/splearn/` and sign in as `aluno@demo.local`, `formador@demo.local` or `admin@demo.local`. The password is `demo-1234`.

For different MySQL credentials, set `SP_DB_USER` and `SP_DB_PASS` in `.env` (ignored by git).

## Rules

**Code and languages**
- Code, file names, variables and translation keys are in **English**. Visible text goes into `lang/*.json` and is never hard-coded in pages.
- `lang/pt.json` and `lang/en.json` must have **the same keys** and the same placeholders (`:name`, `:n`).
- No new libraries without an approved issue.

**Interface**
- **Mobile first**: test at 360 px wide before the large screen. Touch targets of at least 44 px.
- **Accessibility**: a `label` on every field, an `aria-label` on icon-only buttons, visible focus and enough contrast in both themes.
- Use the colour variables (`--primary`, `--line`, …), never fixed colours.

**Security** (required)
- SQL only through prepared statements.
- Everything printed into HTML goes through `e()`. In JavaScript, use `textContent`, never `innerHTML` with data.
- Every form and every request that changes data carries CSRF (`csrf_field()` and `csrf_valid()`).
- Check permissions, never roles: `can('reports.view')` and `'permission' => ...` in `render_page()`. Hiding a menu item is not enough.
- Never commit secrets.

**Database**
- One change = one new file in `database/migrations/` (`004_description.sql`). Never edit a migration that has been released.

## Check before sending

Run `php tools/check.php` (PHP syntax, translations, every `plugin.json`) and `php tools/smoke.php http://localhost/splearn` (sign-in, roles, CSRF, API; needs `install.php --demo`). GitHub runs the same checks on every pull request. Then test by hand on a phone (or the browser's phone mode), in both themes and both languages.

## Pull requests

1. Branch from `main`: `feat/note-export`, `fix/player-ios`, …
2. Make small commits with clear messages (`Add note export to lessons page`).
3. Describe what, why and how you tested; add screenshots for interface changes.
4. Sign the CLA when the bot asks: `I have read the CLA Document and I hereby sign the CLA`
5. A maintainer reviews. Change requests are normal and nothing personal.
