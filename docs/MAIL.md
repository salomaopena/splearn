# E-mail e notificações

> **English summary.** E-mail is sent by `includes/mailer.php` with three drivers: `log` (development, writes `storage/mail.log`), `mail` (PHP `mail()`) and `smtp` (a built-in SMTP client with STARTTLS/SSL and AUTH, no library needed). Put the SMTP password in `config/mail.local.php` (git-ignored) or `SP_SMTP_PASS`. Notifications (`includes/notifications.php`) appear under the bell in the top bar and are e-mailed in the recipient's language, unless the user turns e-mails off on the profile page. Admins test the setup in **Admin → E-mail**.

## Escolher o método

Em `config/app.php`, secção `mail`:

| `driver` | O que faz | Quando usar |
|---|---|---|
| `log` | Escreve as mensagens em `storage/mail.log`; nada sai do computador | desenvolvimento (por defeito) |
| `mail` | Usa a função `mail()` do PHP | alojamentos que já têm correio configurado |
| `smtp` | Liga-se a um servidor SMTP com o cliente incluído | produção: Gmail, Outlook/Microsoft 365, Zoho, cPanel, Mailpit… |

## Configurar SMTP

1. Em `config/app.php`:

```php
'mail' => [
    'driver'    => 'smtp',
    'from'      => 'ead@escola.ao',
    'from_name' => 'EaD da Escola',
    'smtp'      => [
        'host'       => 'mail.escola.ao',
        'port'       => 587,          // 587 com 'tls' (STARTTLS) · 465 com 'ssl'
        'encryption' => 'tls',
        'user'       => 'ead@escola.ao',
    ],
],
```

2. A palavra-passe **nunca** vai para `config/app.php` (que está no Git). Cria `config/mail.local.php` (está no `.gitignore`):

```php
<?php
return ['smtp' => ['pass' => 'a-palavra-passe-da-caixa']];
```

   Ou define a variável de ambiente `SP_SMTP_PASS`. Também existem `SP_SMTP_HOST`, `SP_SMTP_PORT`, `SP_SMTP_USER` e `SP_SMTP_ENCRYPTION`.

3. Entra como administrador e abre **Admin → E-mail** → «Enviar teste». Se falhar, a página mostra a resposta do servidor (sem a palavra-passe).

Notas:
- Gmail e Microsoft 365 pedem uma **palavra-passe de aplicação** (com verificação em dois passos ativa), não a palavra-passe normal.
- O certificado TLS do servidor é verificado. Com um servidor interno de teste sem TLS, usa `'encryption' => 'none'`.
- Em produção, define também `public_url` em `config/app.php`: é o endereço usado nas ligações dos e-mails.

## Notificações

São criadas a partir dos eventos do núcleo (ver [PLUGINS.md](PLUGINS.md)):

| Tipo | Quem recebe | Quando |
|---|---|---|
| `enroll_request` | formadores e administradores | um aluno pede para entrar num curso com aprovação |
| `enroll_added` | o aluno | o formador inscreve-o ou aprova o pedido |
| `enroll_removed` | o aluno | o formador retira-o do curso |
| `cert_issued` | o aluno | o certificado é emitido (com o código) |
| `cert_revoked` / `cert_restored` | o aluno | o formador revoga ou repõe o certificado |

- Aparecem no **sino** da barra de topo, com o número por ler, e em `pages/notifications.php`.
- Também seguem por e-mail, na língua do destinatário (guardada ao entrar e no perfil). O e-mail é enviado **depois** de a página responder, para um servidor lento não atrasar o clique.
- Cada pessoa pode desligar os e-mails em **Perfil → Notificações**. Os e-mails de recuperação da palavra-passe são sempre enviados.
- Os textos estão em `lang/*.json`, com as chaves `notif.<tipo>`.

### Num plugin

```php
hook_on('quiz.submitted', function (array $e) {
    if ($e['passed']) {
        notify($e['user_id'], 'my_plugin_quiz_passed', ['course' => $e['course']], 'pages/quizzes.php');
    }
});
```

O plugin acrescenta a chave `notif.my_plugin_quiz_passed` ao seu `lang/*.json`. Um parâmetro `course` com o identificador de um curso é trocado pelo título do curso.
