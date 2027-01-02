# E-mail e notificações

> **English summary.** E-mail is sent by Laravel with three drivers: `log` (development, writes `storage/logs/mail.log`), `mail` (PHP `mail()`) and `smtp`. Put the SMTP password in `.env` (`SP_SMTP_PASS`). Notifications (`app/Support/Notifications.php`) appear under the bell in the top bar and are e-mailed in the recipient's language, unless the user turns e-mails off on the profile page. Admins test the setup in **Admin → E-mail**.

> ⚠️ A página **Admin → E-mail** e as notificações pedidas por plugins chegam na etapa 4. Até lá, para testar o envio, pede uma recuperação de palavra-passe ([plano](ROADMAP.md#passagem-para-laravel)).

## Escolher o método

No ficheiro `.env`, chave `SP_MAIL_DRIVER`:

| Valor | O que faz | Quando usar |
|---|---|---|
| `log` | Escreve as mensagens em `storage/logs/mail.log`; nada sai do computador | desenvolvimento (por defeito) |
| `mail` | Usa a função `mail()` do PHP | alojamentos que já têm correio configurado |
| `smtp` | Liga-se a um servidor SMTP com o cliente incluído | produção: Gmail, Outlook/Microsoft 365, Zoho, cPanel, Mailpit… |

## Configurar SMTP

1. No `.env` (não está no Git; o modelo é `.env.example`):

```
SP_MAIL_DRIVER=smtp
SP_MAIL_FROM=ead@escola.ao
SP_MAIL_FROM_NAME="EaD da Escola"
SP_SMTP_HOST=mail.escola.ao
SP_SMTP_PORT=587
SP_SMTP_ENCRYPTION=tls
SP_SMTP_USER=ead@escola.ao
SP_SMTP_PASS="a-palavra-passe-da-caixa"
```

   Porta 587 com `tls` (STARTTLS) ou 465 com `ssl`.

2. Entra como administrador e abre **Admin → E-mail** → «Enviar teste». Se falhar, a página mostra a resposta do servidor (sem a palavra-passe).

Notas:
- Gmail e Microsoft 365 pedem uma **palavra-passe de aplicação** (com verificação em dois passos ativa), não a palavra-passe normal.
- O certificado TLS do servidor é verificado. Com um servidor interno de teste sem TLS, usa `SP_SMTP_ENCRYPTION=none`.
- Em produção, define também `SP_PUBLIC_URL`: é o endereço usado nas ligações dos e-mails.

## Notificações

São criadas a partir dos eventos do núcleo (ver [PLUGINS.md](PLUGINS.md)):

| Tipo | Quem recebe | Quando |
|---|---|---|
| `enroll_request` | formadores e administradores | um aluno pede para entrar num curso com aprovação |
| `enroll_added` | o aluno | o formador inscreve-o ou aprova o pedido |
| `enroll_removed` | o aluno | o formador retira-o do curso |
| `cert_issued` | o aluno | o certificado é emitido (com o código) |
| `cert_revoked` / `cert_restored` | o aluno | o formador revoga ou repõe o certificado |

- Aparecem no **sino** da barra de topo, com o número por ler, e na página **Notificações**.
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
