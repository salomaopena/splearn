# Open Badges 3.0

> **English summary.** Every certificate can also be downloaded as an **Open Badge 3.0** (1EdTech): a W3C Verifiable Credential 2.0 of type `OpenBadgeCredential`, signed as a VC-JWT with RS256. Students keep it in a digital wallet or upload it to other platforms; anyone can check the signature with the public key at `badge.php?jwks`. The student is identified by a salted SHA-256 hash of the e-mail, never by the e-mail. The private key is created on first use in `storage/badge-key.pem`: back it up, and never publish it.

> ⚠️ Ainda não está na versão em Laravel: chega na etapa 3. O código está em `legacy/` ([plano](ROADMAP.md#passagem-para-laravel)).

## O que o aluno vê

Na página do certificado, o dono vê o botão **Open Badge**, que descarrega um ficheiro `open-badge-XXXX-XXXX-XXXX.jwt`. Esse ficheiro:

- pode ser guardado numa carteira digital de credenciais ou enviado para plataformas que aceitem Open Badges 3.0;
- leva a assinatura da plataforma: ninguém o pode alterar sem que a verificação falhe;
- continua a apontar para a página pública do certificado, onde se vê se foi revogado.

Qualquer pessoa vê os mesmos dados, sem assinatura, em **Ver os dados verificáveis** (`badge.php?c=CÓDIGO`).

## Endereços

| Endereço | O que devolve |
|---|---|
| `badge.php?c=CÓDIGO` | A credencial em JSON-LD (para ler) |
| `badge.php?c=CÓDIGO&format=jwt` | A credencial assinada (VC-JWT, `application/vc+jwt`) |
| `badge.php?issuer` | O perfil do emissor (a plataforma) |
| `badge.php?jwks` | As chaves públicas (JWK Set) |
| `badge.php?achievement=SLUG` | O que o badge certifica (cursos publicados) |

Um certificado revogado deixa de dar badge (`410 Gone`). Todos os endereços aceitam pedidos de outros sites (CORS), porque são as carteiras e os verificadores que os consultam.

## Como é feito

- **Formato:** contexto `https://www.w3.org/ns/credentials/v2` e `https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json`, tipo `["VerifiableCredential", "OpenBadgeCredential"]`, data em `validFrom`.
- **Conquista:** `achievementType: "Certificate"`, com o nome e a descrição do curso, e critério "ver todas as aulas (e cumprir a nota mínima, quando existe)".
- **Aluno:** `IdentityObject` com `identityHash = "sha256$" + sha256(e-mail + sal)`. O sal é fixo por certificado, para o mesmo badge sair sempre igual.
- **Assinatura:** JWT com `alg: RS256` (chave RSA de 3072 bits). O cabeçalho leva a chave pública (`jwk`) e o `kid` aponta para `badge.php?jwks#<impressão digital RFC 7638>`. O payload é a própria credencial, mais `iss` (o emissor), `jti` (o endereço do certificado) e `nbf` (a data de emissão).
- **Código:** `legacy/includes/badges.php` e `legacy/badge.php`.

## Em produção

- **Endereço público:** define `SP_PUBLIC_URL` no `.env`. Os endereços dentro do badge (emissor, certificado, chaves) usam-no; se mudares de domínio depois, os badges antigos deixam de se verificar.
- **Cópia da chave:** faz uma cópia de segurança de `storage/badge-key.pem`. Se a perderes, a plataforma cria outra e os badges já emitidos deixam de bater certo com a chave publicada.
- **Segredo da chave:** nunca a ponhas no git nem num sítio servido pela web (a pasta `storage/` está bloqueada por `.htaccess`).
- **Windows (XAMPP):** o PHP precisa do ficheiro `openssl.cnf` para criar a chave. A plataforma procura-o em `php/extras/ssl/`; noutro sítio, define a variável `OPENSSL_CONF`.

## Ainda por fazer

- Lista de estado (Bitstring Status List) para os verificadores saberem de uma revogação sem abrir a página do certificado.
- Imagem do badge (opcional na norma).
- Assinatura em Data Integrity `eddsa-rdfc-2022`, a outra forma aceite pela norma.
- Testar com o validador oficial da 1EdTech antes de pedir a certificação.
