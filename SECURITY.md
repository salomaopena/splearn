# Política de segurança · Security policy

🇵🇹 Português primeiro · 🇬🇧 [English below](#english)

## Como comunicar uma falha

**Não abras uma *issue* pública** e não fales da falha em lado nenhum antes de ela estar corrigida.

Usa a comunicação privada do repositório: separador **Security → Report a vulnerability**. Só os mantenedores veem a mensagem.

Inclui, se puderes:
- o que é a falha e o que permite fazer (ler dados de outro aluno, entrar sem palavra-passe, …);
- os passos para a reproduzir, com o pedido HTTP ou o código mínimo;
- a versão (`version` em `config/splearn.php`) ou o *commit*;
- se a encontraste num servidor real, qual (só para o podermos avisar).

## O que podes esperar

| Prazo | O quê |
|---|---|
| até 5 dias úteis | confirmamos que recebemos a mensagem |
| até 15 dias úteis | dizemos se é uma falha e qual a gravidade |
| até 90 dias | publicamos a correção e um aviso (*security advisory*) |

Damos-te crédito no aviso, se quiseres. O projeto é mantido por voluntários e **não paga recompensas** (*bug bounty*).

Se a falha já estiver a ser usada, dizemo-lo no aviso e corrigimos o mais depressa possível, sem esperar pelos 90 dias.

## Versões com correções

Enquanto o projeto estiver em `0.x`, só a **versão mais recente** recebe correções de segurança. Atualiza sempre para a última.

## Âmbito

**Dentro do âmbito**: o código deste repositório (núcleo e plugins de `plugins/`). Por exemplo:
- acesso a páginas ou dados sem a permissão certa;
- XSS, injeção de SQL, CSRF, redirecionamento aberto;
- falhas na sessão, no início de sessão, na recuperação de palavra-passe ou nos limites de tentativas;
- ficheiros internos (tudo o que está fora de `public/`, como `.env` e `storage/`) servidos pela web;
- uma licença falsa ou alterada aceite como válida (ver abaixo).

**Fora do âmbito**:
- instalações mal configuradas: contas de demonstração num servidor público, site que não aponta para `public/` e Apache sem `AllowOverride`, MySQL sem palavra-passe;
- bibliotecas de terceiros (Laravel, Bootstrap, Chart.js): comunica-as aos respetivos projetos;
- ataques que exigem acesso de administrador ao servidor;
- negação de serviço por volume de pedidos;
- **remover a verificação de licença do código.** O núcleo é AGPL e qualquer pessoa pode alterá-lo; isso não é uma falha. Mas aceitar um ficheiro de licença **forjado** sem alterar o código é uma falha, e queremos saber.

## Testar com responsabilidade

Testa numa instalação tua (`php artisan splearn:demo`), nunca no servidor de uma escola sem autorização escrita. Não acedas, alteres nem apagues dados de outras pessoas. Se, sem querer, vires dados pessoais, para, não os guardes e diz-nos. Quem segue estas regras de boa-fé não será alvo de queixa por parte do projeto.

---

<a id="english"></a>
# Security policy (English)

## Reporting a vulnerability

**Do not open a public issue** and do not discuss the problem anywhere before it is fixed.

Use the repository's private reporting: **Security → Report a vulnerability**. Only the maintainers see it. Include, if you can:
- what the problem lets someone do;
- steps to reproduce it, with the HTTP request or minimal code;
- the version (`version` in `config/splearn.php`) or commit;
- if you found it on a live server, which one (so we can warn them).

## What to expect

| Within | What |
|---|---|
| 5 working days | we acknowledge your report |
| 15 working days | we confirm whether it is a vulnerability and how severe it is |
| 90 days | we publish the fix and a security advisory |

We credit you in the advisory if you wish. The project is run by volunteers and **does not pay bounties**. If the problem is already being exploited, we say so in the advisory and fix it as fast as we can, without waiting 90 days.

## Supported versions

While the project is at `0.x`, only the **latest release** gets security fixes.

## Scope

**In scope**: the code in this repository (core and plugins in `plugins/`), for example:
- missing permission checks;
- XSS, SQL injection, CSRF, open redirects;
- flaws in sessions, sign-in, password reset or rate limits;
- internal files (anything outside `public/`, such as `.env` and `storage/`) served over the web;
- a forged or modified licence file accepted as valid.

**Out of scope**:
- misconfigured installations (demo accounts on a public server, a site not pointed at `public/` with Apache without `AllowOverride`, MySQL without a password);
- third-party libraries: report those to their projects;
- attacks that need administrator access to the server;
- volume-based denial of service;
- **removing the licence check from the code.** The core is AGPL and anyone may change it; that is not a vulnerability. A **forged** licence file accepted by unmodified code is one, and we want to hear about it.

## Testing responsibly

Test on your own installation (`php artisan splearn:demo`), never on a school's server without written permission. Do not access, change or delete other people's data. If you come across personal data, stop, do not keep it, and tell us. We will not pursue anyone who follows these rules in good faith.
