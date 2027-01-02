# Cursos · Courses

> **English summary.** Each course is a folder `courses/<slug>/` with a `course.json` file (schema: `courses/course.schema.json`) and its own `media/` folder for captions and images. Teachers and admins create and edit courses in the interface (the "Edit course" tab, `pages/course-edit.php`) or with `php tools/courses.php new <slug>`; the editor validates the course before saving, keeps the previous version in `storage/course-history/` and never changes lesson ids. Students who complete every lesson get a certificate with a public verification page (`/certificate/CODE`); turn it off with `"certificate": false`. Drafts are visible only to teachers and admins. Students must enroll in a course to follow it; each course sets `"enrollment"` to `open` (one click), `approval` (a teacher approves) or `closed` (teachers enroll students in Participants). Students' progress is stored in MySQL under the course slug and lesson ids, so never rename them once published. Course content is open: CC BY-SA 4.0 unless the course says otherwise.

> ⚠️ O editor de cursos, o envio de vídeos, os Participantes (e com eles revogar um certificado) e o comando `tools/courses.php` ainda não estão na versão em Laravel: por agora, um curso cria-se copiando uma pasta de `courses/` ([plano](ROADMAP.md#passagem-para-laravel)).

Cada curso é **uma pasta** com um ficheiro `course.json`. Não é preciso mexer em PHP nem na base de dados para criar um curso.

Assim, os cursos podem:
- ter versões no git, como o código;
- ser revistos num *pull request*;
- ser traduzidos por voluntários;
- ser copiados de uma escola para outra.

```
courses/
├─ course.schema.json            regras do formato (os editores mostram erros e sugestões)
└─ programacao-web/              o "slug": endereço do curso, sem espaços nem acentos
   ├─ course.json                títulos, módulos, aulas, vídeos
   └─ media/                     legendas (.vtt), imagens; vídeos pequenos
      ├─ captions-pt.vtt
      └─ captions-en.vtt
```

## Editar na interface

Professores e administradores têm no menu **Editar curso**. Na Visão geral há também o botão «Editar curso», e no catálogo o botão «Novo curso».

- **Novo curso:** escreve o título e o nome da pasta (o *slug*, sugerido a partir do título). O curso nasce como rascunho, com um módulo, uma aula e um vídeo de exemplo.
- **Detalhes:** título e descrição em cada língua da interface, formador, estado (rascunho ou publicado), nível, datas, etiquetas, capa.
- **Vídeos:** endereço ou ficheiro, duração, imagem de pré-visualização, legendas por língua, créditos. Um vídeo usado por alguma aula não pode ser apagado.
- **Módulos e aulas:** adicionar, apagar e mudar a ordem com as setas. Uma aula pode passar para o módulo anterior ou seguinte. O número ao lado de uma aula indica quantos alunos já a começaram.
- **Ficheiros:** enviar legendas `.vtt` (até 1 MB) e imagens JPG, PNG ou WebP (até 2 MB) para `media/`. Os vídeos grandes copiam-se para a pasta diretamente ou ficam alojados noutro serviço.

Como funciona:
- Os botões de adicionar, apagar e mover **só mudam o formulário**. Nada é gravado até carregares em **Guardar**. Se saíres da página com alterações por guardar, o navegador avisa.
- Antes de gravar, o curso é validado com as mesmas regras de `php artisan splearn:check`. Se houver erros, nada é gravado e os erros aparecem no topo.
- A versão anterior fica em `storage/course-history/<slug>/` (as últimas 20). Para voltar atrás, copia uma delas para `courses/<slug>/course.json`.
- Se outra pessoa gravou o mesmo curso depois de abrires o editor, a gravação é recusada para não apagar o trabalho dela.
- O editor nunca muda o `slug` nem o código (`id`) das aulas, para não perder o progresso dos alunos.
- Campos que o editor não mostra (por exemplo, legendas numa terceira língua) ficam como estavam.
- O servidor precisa de poder escrever em `courses/` e em `storage/`. Num servidor Linux: `chown -R www-data courses storage`.

## Criar um curso na linha de comandos

```bash
php tools/courses.php new python-para-dados "Python para dados" "Python for data"
```

Isto cria `courses/python-para-dados/` como **rascunho**, com um módulo e uma aula para editar (igual ao botão «Novo curso»).

Depois:
1. Edita na interface ou no `course.json`. O VS Code mostra os erros enquanto escreves, graças à linha `"$schema"`.
2. Põe os vídeos em `media/` ou usa endereços `https://` (ver [Vídeos](#vídeos)).
3. Corre `php artisan splearn:check` para verificar o curso.
4. Muda `"status"` para `"published"`. O curso aparece no catálogo.

`php tools/courses.php list` mostra todos os cursos e os erros que tiverem.

## O ficheiro course.json

```json
{
  "$schema": "../course.schema.json",
  "slug": "python-para-dados",
  "title": { "pt": "Python para dados", "en": "Python for data" },
  "lead":  { "pt": "Uma frase sobre o curso.", "en": "One sentence about the course." },
  "instructor": "Nome do formador",
  "level": "beginner",
  "language": "pt",
  "license": "CC-BY-SA-4.0",
  "status": "draft",
  "tags": ["Python", "Dados"],
  "starts": "2027-02-01",
  "ends": "2027-06-30",
  "cover": "media/capa.webp",
  "videos": {
    "intro": {
      "src": "media/intro.mp4",
      "type": "video/mp4",
      "duration": "4:12",
      "poster": "media/intro.webp",
      "audio": "media/intro.m4a",
      "captions": { "pt": "media/intro.pt.vtt", "en": "media/intro.en.vtt" },
      "credit": "Gravado por …",
      "credit_url": "https://…"
    }
  },
  "modules": [
    {
      "title": { "pt": "Primeiros passos", "en": "First steps" },
      "hours": 6,
      "lessons": [
        { "id": "1-1", "title": { "pt": "Boas-vindas", "en": "Welcome" }, "video": "intro" }
      ]
    }
  ]
}
```

| Campo | Obrigatório | Notas |
|---|---|---|
| `slug` | sim | Igual ao nome da pasta. **Não mudar depois de publicado**: o progresso dos alunos está guardado com ele. |
| `title`, `lead` | `title` sim | Texto simples ou `{"pt": …, "en": …}`. Falta uma língua? Usa-se a outra. |
| `status` | sim | `draft` (só formadores e administradores veem) ou `published`. |
| `level` | não | `beginner`, `intermediate`, `advanced`. |
| `license` | não | Licença do conteúdo. Recomendado: `CC-BY-SA-4.0`. |
| `tags`, `starts`, `ends`, `instructor` | não | Aparecem na página do curso e no catálogo. |
| `cover` | não | Imagem de capa, no catálogo e na página do curso. No editor, **Enviar capa** aceita JPG, PNG ou WebP até 8 MB (ou menos, se o PHP tiver um limite menor) e guarda uma versão leve em WebP, sem os dados da fotografia. Melhor uma imagem larga, por exemplo 1600 × 700. |
| `videos` | sim | Lista de vídeos com um nome curto. Várias aulas podem usar o mesmo vídeo. |
| `modules[].lessons[].id` | sim | Único no curso. **Não mudar depois de publicado.** Pode repetir-se noutros cursos. |

## Vídeos

O `src` de um vídeo pode ser:

- **Um ficheiro enviado no editor** (MP4 com H.264, ou WebM). O botão «Enviar vídeo» manda o ficheiro aos bocados, por isso funciona em alojamentos com limites baixos de `upload_max_filesize`, e continua onde parou se a rede falhar. O endereço, o tipo e a duração ficam preenchidos; falta só guardar o curso. O tamanho máximo é `video_max_mb` em `config/splearn.php` (500 MB; `0` desliga os envios). Os envios a meio ficam em `storage/video-uploads/` e são apagados ao fim de 3 dias.
- **Um vídeo do YouTube**: cola o endereço do vídeo (`watch?v=`, `youtu.be`, `shorts` ou `live`; listas e canais não). Serve para vídeos públicos ou não listados que permitam incorporação. O progresso, as notas, a transcrição (se houver `captions`) e a conclusão aos 90 % funcionam como nos outros. Não dá para guardar sem rede, e nada é pedido ao YouTube antes de o aluno carregar em reproduzir.
- **Outro endereço** `https://…` direto para um ficheiro `.mp4` ou `.webm`, ou um ficheiro copiado para `media/`.

Os `.mp4`/`.webm` ficam fora do git (`.gitignore`): ao mudar de servidor, copia a pasta `media/` à parte.

- Para quem tem pouca rede, prefere vídeos de 480p a 720p com boa compressão, e dá sempre **legendas**: muita gente vê sem som ou em ambientes barulhentos.
- `duration` (`m:ss`) aparece antes de o vídeo carregar. Escreve a duração real (nos vídeos do YouTube tem de ser à mão).

### Legendas

São ficheiros WebVTT (`.vtt`), um por língua:

```
WEBVTT

00:00:00.000 --> 00:00:04.000
Bem-vindos ao curso.
```

O leitor mostra a legenda da língua da interface. Se não existir, o botão de legendas fica escondido.

As legendas servem também de **transcrição**: cada aula com legendas locais (em `media/`) ganha a aba **Transcrição**, onde o aluno lê o texto e carrega numa frase para ouvir a partir daí. Não é preciso escrever mais nada.

### Só áudio e só texto

Por baixo do vídeo, o aluno escolhe **Ver como: Vídeo · Só áudio · Só texto**. A escolha fica guardada no aparelho e vale para todas as aulas.

- **Só texto** não descarrega o vídeo: mostra a transcrição no lugar do leitor.
- **Só áudio** aparece só quando o vídeo tem um campo `audio` com uma versão só de som (`.m4a` ou `.mp3`, até 30 MB pelo editor). Uma aula de 10 minutos em áudio mono a 48 kbit/s gasta cerca de 4 MB, contra 50 a 100 MB em vídeo.
- Para tirar o som de um vídeo com o [FFmpeg](https://ffmpeg.org/): `ffmpeg -i aula.mp4 -vn -ac 1 -c:a aac -b:a 48k -movflags +faststart aula.m4a`
- **Guardar para ver sem rede** guarda os ficheiros do modo escolhido: em só áudio, o áudio em vez do vídeo; em só texto, apenas a página e as legendas.

## Inscrição dos alunos

Os alunos veem todos os cursos publicados no catálogo, mas só seguem as aulas dos cursos em que estão **inscritos**. Professores e administradores abrem todos os cursos sem se inscreverem.

Cada curso escolhe como os alunos entram, no campo `"enrollment"` do `course.json` ou em **Editar curso → Detalhes → Inscrição**:

| Valor | Como funciona |
|---|---|
| `"open"` (por defeito) | O aluno carrega em «Inscrever-me» no catálogo ou na página do curso. |
| `"approval"` | O aluno carrega em «Pedir inscrição»; o pedido aparece em **Participantes** para o formador aprovar ou recusar. |
| `"closed"` | Só o formador ou a escola inscrevem, em **Participantes → Inscrever alunos** (pode colar-se uma lista de e-mails). |

- Quem não está inscrito vê a página de entrada do curso: descrição, programa e o botão de inscrição. As aulas e a API de progresso ficam fechadas.
- Em **Participantes** o formador vê os inscritos com o progresso e o último acesso, aprova pedidos e remove alunos.
- Sair do curso ou ser removido **não apaga o progresso**: ao voltar, o aluno continua onde estava.
- Na atualização para a versão 0.6.0, quem já tinha progresso num curso ficou inscrito nele automaticamente.
- Os plugins podem reagir aos eventos `enrollment.requested`, `enrollment.created` e `enrollment.removed` (ver [PLUGINS.md](PLUGINS.md)), por exemplo para enviar um e-mail.

## Certificados

Quem conclui **todas as aulas** de um curso vê, na página do curso, o botão «Obter certificado».

- O certificado tem um **código** (por exemplo `7KQ4-M2XA-9RTP`) e uma página pública, `/certificate/CÓDIGO`, que qualquer pessoa abre sem conta: uma escola, um empregador. A página diz se o certificado é válido. Os endereços antigos (`certificate.php?c=CÓDIGO`) continuam a funcionar.
- «Imprimir ou guardar PDF» dá uma página A4 deitada, pronta a imprimir.
- O nome do aluno, o título do curso e a carga horária ficam **copiados** no momento da emissão: mudar o curso depois não altera certificados já emitidos.
- O aluno encontra os seus em **Certificados** (menu lateral). O formador vê quem tem certificado em **Participantes** e pode **revogá-lo** (a página pública passa a dizer «revogado») ou repô-lo.
- Para um curso não emitir certificados: `"certificate": false` no `course.json`, ou **Editar curso → Detalhes → Certificado**.
- Para exigir também uma nota mínima nas avaliações: `"certificate_grade": 50` (percentagem), ou **Editar curso → Detalhes → Nota mínima para o certificado**. A nota do curso é a média da melhor tentativa em cada avaliação; uma avaliação por fazer conta 0.
- Em produção, define `SP_PUBLIC_URL` no `.env` (por exemplo `https://escola.ao/ead`): é o endereço impresso no certificado.
- Os plugins podem reagir a `certificate.issued`, `certificate.revoked` e `certificate.restored`.

## Avaliações

Cada módulo pode terminar com **uma avaliação**, corrigida automaticamente. Cria-se em **Editar curso → Módulos e aulas → Adicionar avaliação**, ou no `course.json`, dentro do módulo:

```json
"quiz": {
  "id": "m1-quiz",
  "title": { "pt": "Avaliação: fundamentos da web", "en": "Quiz: web fundamentals" },
  "pass": 60,
  "attempts": 3,
  "questions": [
    { "id": "q1", "type": "single", "text": "Que protocolo usa o navegador?", "options": ["FTP", "HTTP", "SMTP"], "answer": 1,
      "explain": "O navegador faz pedidos HTTP." },
    { "id": "q2", "type": "multiple", "text": "Quais fazem parte do XAMPP?", "options": ["Apache", "Photoshop", "PHP"], "answer": [0, 2] },
    { "id": "q3", "type": "truefalse", "text": "O PHP corre no navegador.", "answer": false },
    { "id": "q4", "type": "short", "text": "Porta do HTTPS?", "answer": ["443"] }
  ]
}
```

- **Tipos:** `single` (escolha única; `answer` é o número da opção, a primeira é 0), `multiple` (várias certas; lista de números), `truefalse` (`true` ou `false`) e `short` (resposta curta; lista das respostas aceites, sem contar maiúsculas, acentos, espaços a mais e pontuação final).
- `pass`: percentagem para aprovar (por defeito 50). `attempts`: número de tentativas, 0 = ilimitadas (por defeito). Conta a **melhor** tentativa.
- `explain` (opcional) aparece ao aluno depois de ser aprovado ou de esgotar as tentativas. Antes disso, o aluno só vê que respostas acertou: as respostas certas nunca vão para a página antes da correção.
- No editor, as opções escrevem-se uma por linha; na língua principal do curso, as certas começam por `*`.
- O `id` da avaliação guarda as tentativas: não o mude depois de publicar. As tentativas ficam na tabela `quiz_attempts`.
- O aluno vê as avaliações no separador **Avaliações** e as que faltam em **Próximas atividades**, na página do curso. O formador vê a **Pauta** (melhor nota de cada aluno, média da turma, exportação CSV).
- Os plugins podem reagir a `quiz.submitted`.

## Cursos existentes e progresso

- O progresso, as notas e o tempo visto ficam na base de dados, com o `slug` do curso e o `id` da aula.
- **Acrescentar** aulas ou módulos a um curso publicado é seguro.
- **Remover** uma aula: o progresso antigo dessa aula deixa de contar, mas não é apagado.
- **Mudar** um `id` ou o `slug` faz o progresso "desaparecer" para os alunos. Se for mesmo preciso, migra os dados em SQL (`UPDATE lesson_progress SET lesson_id = …`).
- O curso que abre primeiro é `default_course` em `config/splearn.php`. Depois, cada pessoa fica no último curso que abriu.

## Licença do conteúdo

Os cursos deste repositório estão em **CC BY-SA 4.0**: qualquer pessoa pode usá-los e adaptá-los, desde que diga de onde vieram e partilhe as alterações com a mesma licença. Um curso pode ter outra licença no campo `license`. Quem contribui com um curso assina o mesmo [CLA](../CLA.md) que para o código.
