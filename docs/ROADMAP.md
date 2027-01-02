# Roteiro · plataforma de EaD &lt;SP/&gt;

> **English summary.** A lightweight, open-source e-learning platform for Portuguese-speaking countries, built for slow and expensive internet. It does not try to replace Moodle, Udemy or Coursera. It focuses on four things: it works offline and saves mobile data; courses are kept as open files that anyone can improve, like code; learning is hands-on, with exercises checked automatically; and teachers get early warnings about students at risk, with clear reasons and private data. It runs on cheap hosting or a school's own server. Contributions in Portuguese and English are welcome.

## Porquê mais uma plataforma

O Moodle faz quase tudo, mas é pesado de instalar, de manter e de usar no telemóvel. A Udemy e a Coursera são lojas de cursos: o professor não controla a plataforma, e o aluno precisa de boa internet e de cartão internacional.

Em Angola e noutros países lusófonos, o que trava o ensino a distância é quase sempre o mesmo: dados móveis caros, rede instável, telemóveis modestos e pouca gente para manter servidores. Este projeto parte desses limites.

**Posicionamento:** uma plataforma de EaD leve, lusófona e pensada para funcionar sem internet, em que os cursos são conteúdo aberto que a comunidade pode melhorar.

## Princípios

1. **Telemóvel primeiro e poucos dados.** Cada página tem de abrir bem num Android de gama baixa, com 3G.
2. **Instalação simples.** Tem de correr em PHP e MySQL, num alojamento partilhado barato, no XAMPP ou num Raspberry Pi na rede da escola.
3. **O aluno é dono dos seus dados.** Pode exportá-los e apagá-los, e nada é recolhido sem necessidade.
4. **Ligar-se a outros sistemas em vez de concorrer com eles.** Usar normas abertas (LTI, xAPI, Open Badges) para encaixar no Moodle ou no sistema académico de uma universidade.
5. **Português e inglês desde o início,** e aberto a línguas nacionais.

## Diferenciais propostos

Estão por ordem de impacto e de viabilidade. O ★ marca as funcionalidades que dão identidade ao projeto.

### ★ 1. Modo offline e de poupança de dados
- Aplicação web instalável (PWA): descarregar uma aula ou um módulo inteiro com Wi-Fi e estudar sem rede. O progresso fica guardado e sincroniza quando a ligação volta.
- Escolha de qualidade, incluindo **só áudio** e **só transcrição** para quem tem poucos dados. Cada aula mostra o tamanho antes de descarregar ("esta aula gasta 38 MB").
- **Modo escola:** um servidor na rede local (Raspberry Pi ou PC) serve os vídeos sem gastar internet, e sincroniza com o servidor central à noite.

### ★ 2. Cursos como código aberto
- Cada curso é uma pasta de ficheiros Markdown e YAML (aulas, questionários, materiais) num repositório Git.
- Qualquer pessoa pode propor correções ou traduções por *pull request*. Outro professor pode copiar (*fork*) um curso e adaptá-lo à sua turma.
- Os cursos têm versões, com licença Creative Commons por curso, e podem ser importados com um comando.
- É o que mais diferencia o projeto: transforma a comunidade em autora de conteúdo, não só de código.

### ★ 3. Aprender a fazer
- ~~Exercícios de programação no navegador (HTML, CSS e JavaScript, e Python via Pyodide), verificados automaticamente com testes~~ ✅ (plugin `exercises`, para praticar).
- Provas de código com nota: um serviço de correção opcional, à parte, que corre o código isolado num servidor próprio (VPS) e responde por API.
- ~~**Laboratórios de cibersegurança** ao estilo de um CTF: desafios com *flags*, pistas e pontuação, ligados às aulas~~ ✅ (plugin `ctf`).
- Revisão entre pares nos projetos, com uma grelha de avaliação dada pelo professor.

### ★ 4. Alertas de risco de abandono, explicáveis
- Indicadores simples a partir do que a plataforma já regista: tempo realmente visto (já existe), entregas, acessos e notas.
- Avisos ao formador do tipo "a Joana não abre o curso há 9 dias e tem 2 entregas em atraso", sempre **com o motivo**. Uma pontuação sem explicação não serve ao professor.
- O modelo é aberto e auditável e corre no próprio servidor, sem enviar dados para fora.

### 5. Discussão ligada ao vídeo
- ~~Perguntas e respostas associadas a um minuto da aula, partilhadas com a turma; o formador marca a melhor resposta~~ ✅ (plugin `discussion`).

### 6. Certificados verificáveis
- ~~Certificados com código e página pública de verificação~~ ✅ (v0.7) · ~~código QR~~ ✅ (v0.10) · ~~assinatura no formato Open Badges 3.0~~ ✅ (v0.11).
- Não precisa de blockchain.

### 7. Acessibilidade e línguas
- Transcrição e legendas em todas as aulas, que a comunidade pode corrigir no próprio player.
- Legendas em línguas nacionais (umbundu, kimbundu, kikongo…) feitas por voluntários.
- Contraste, teclado e leitores de ecrã testados em cada versão.

### 8. Turmas e estudo em grupo
- ~~Turmas com datas e mentores, e um calendário que exporta para o Google Calendar e o Outlook (iCal)~~ ✅ (plugin `cohorts`). Falta: grupos de estudo dentro da turma.
- ~~Lembretes por e-mail, e por Telegram ou WhatsApp através de módulos opcionais~~ ✅ (plugin `messaging`).

### 9. Assistente de estudo opcional
- Responde só com base no conteúdo do curso e indica a aula e o minuto de onde tirou a resposta.
- Fica desligado por defeito e pode usar um modelo instalado no próprio servidor. O formador pode rever as respostas.

### 10. Ligação a outros sistemas
- LTI 1.3: abrir uma aula ou um exercício dentro do Moodle.
- xAPI: enviar o registo de atividade para outros sistemas.
- Importar cursos em SCORM, e ~~exportar notas em CSV~~ ✅.
- ~~API para sistemas académicos (utilizadores, inscrições, notas, certificados) com *webhooks* assinados~~ ✅ (plugin pago `sis`).
- ~~Entrar com a conta da escola (OpenID Connect: Google, Microsoft, Keycloak)~~ ✅ (plugin pago `sso`); SAML e LDAP através do Keycloak.
- ~~Cursos pagos: transferência bancária com comprovativo, ou Stripe~~ ✅ (plugin pago `payments`).

## O que já existe

| Área | Estado |
|---|---|
| Layout responsivo (barra com 6 páginas fixas e a que está aberta, menu hambúrguer com todas, menu lateral nos relatórios), tema claro/escuro, PT/EN | ✅ |
| Página do curso e relatórios com dados reais (progresso, aulas onde os alunos param, atividade semanal, alunos parados, exportação CSV) | ✅ |
| Player de vídeo: atalhos, gestos de toque, legendas, velocidade, imagem na imagem | ✅ |
| Progresso em MySQL: retomar, conclusão, tempo realmente visto, notas com minuto, preferências | ✅ |
| Player guarda no navegador quando a API não responde (base para o modo offline) | ✅ |
| Login, registo, recuperação de palavra-passe, papéis e permissões, gestão de utilizadores | ✅ |
| Migrações da base de dados | ✅ |
| Sistema de plugins (manifesto, eventos, menus, permissões, tabelas) e página de administração | ✅ |
| Módulos pagos com licença assinada (Ed25519, sem ligação à internet) | ✅ |
| Licença AGPL-3.0, NOTICE, CONTRIBUTING, CLA com assinatura automática | ✅ |
| Página de perfil (dados, língua, palavra-passe, exportar os meus dados) e envio de e-mail por SMTP | ✅ |
| Vários cursos como ficheiros (`courses/<slug>/course.json`), catálogo, rascunhos | ✅ |
| Temas visuais, incluindo temas pagos de marca própria | ✅ |
| Editor de cursos na interface (valida antes de gravar, histórico de versões, envio de legendas e imagens) | ✅ |
| Inscrição por curso (aberta, com aprovação, fechada) e página de Participantes | ✅ |
| Certificados de conclusão com código e página pública de verificação; revogação pelo formador | ✅ |
| Relatórios com dados reais e contadores reais nos menus | ✅ |
| Avaliações por módulo com correção automática (4 tipos de pergunta), pauta, nota mínima para o certificado | ✅ |
| Notificações na plataforma e por e-mail (inscrições, certificados, lembretes) | ✅ |
| Alertas de alunos em risco, com o motivo de cada alerta e lembrete com um clique | ✅ |
| Código QR nos certificados (gerado no servidor) | ✅ |
| Pesquisa em cursos, aulas, avaliações e notas pessoais | ✅ |
| Importar participantes de CSV; duplicar um curso | ✅ |
| Instalador web (`install/`, com bloqueio até ser apagado) e segredos no `.env` | ✅ |
| PWA instalável: guardar aulas para ver sem rede, fila de progresso que sincroniza, poupança de dados | ✅ |
| Guardar um módulo inteiro; modos só áudio e só texto; foto de perfil; certificados como Open Badges 3.0 assinados | ✅ |
| Plugins livres: discussão ligada ao vídeo, turmas com calendário iCal, alertas por Telegram/WhatsApp, laboratórios CTF | ✅ (desligados por defeito) |
| Plugins pagos: relatórios avançados (instituição, funil por módulo, análise das perguntas), SSO, pagamentos, API para sistemas académicos | ✅ (precisam de licença) |

## Fases

**v0.2 · Base sólida**
- ~~login, registo e recuperação de palavra-passe; papéis e permissões~~ ✅
- ~~perfil do utilizador (nome, mudar palavra-passe) e envio de e-mail por SMTP~~ ✅ · ~~foto de perfil~~ ✅
- ~~cursos como ficheiros~~ ✅ · ~~editor de cursos na interface~~ ✅ · ~~inscrição por curso~~ ✅
- ~~carregamento de vídeos e legendas pelo formador~~ ✅ · ~~vídeos do YouTube nas aulas~~ ✅
- ~~CI no GitHub Actions (verificações + teste de fumo por HTTP)~~ ✅ · testes unitários (PHPUnit) e de interface (Playwright)
- ~~`CONTRIBUTING.md`, CLA, código de conduta, `SECURITY.md`, CI~~ ✅ · modelos de *issues* e de *pull request*
- ~~traduções em `lang/*.json` (formato comum a PHP e Python)~~ ✅

**v0.3 · Funcionar sem internet**
- ~~PWA com descarga de aulas e sincronização de progresso~~ ✅ · ~~poupança de dados~~ ✅ · ~~modo só áudio ou transcrição~~ ✅ · ~~descarregar um módulo inteiro~~ ✅
- ~~relatórios reais a partir de `lesson_progress`~~ ✅ (v0.8, com `activity_daily`)

**v0.4 · Prática**
- ~~exercícios de código verificados automaticamente~~ ✅
- ~~laboratórios de cibersegurança~~ ✅
- revisão entre pares

**v0.5 · Comunidade e confiança**
- ~~discussão ligada ao vídeo~~ ✅, ~~certificados verificáveis~~ ✅, ~~alertas de risco~~ ✅, LTI 1.3

## Como contribuir

Boas primeiras tarefas para quem chega:
- traduzir `lang/en.json` para outra língua
- corrigir legendas e transcrições
- escrever uma aula em Markdown
- melhorar a acessibilidade de um componente
- escrever testes em `tests/`

Regras simples:
- código e nomes em inglês; textos da interface em `lang/`
- cada *pull request* com uma única mudança e uma descrição em português ou inglês
- nada de dependências pesadas sem discussão prévia numa *issue*

## Passagem para Laravel

Decidida a 2027-01-02. Desde o mesmo dia, a versão em Laravel está na pasta principal do projeto e a anterior, em PHP simples, foi apagada à medida que foi substituída. O que falta passar está em [`legacy/`](../legacy/README.md), só para consulta. Enquanto a etapa 4 não acabar, a plataforma não serve para alunos reais. Base de dados, cursos, textos, temas e licenças são os mesmos.

1. **Base** ✅: instalador, entrada, registo, recuperação da palavra-passe, permissões, menu, catálogo, inscrição e página do curso.
2. **Aulas** ✅: leitor de vídeo, progresso, notas pessoais, modo offline, pesquisa, perfil e notificações.
3. **Avaliação** ✅: avaliações, pauta, certificados (com QR e Open Badges) e relatórios, com alunos em risco.
4. **Gestão e plugins**, em quatro partes:
   1. participantes, utilizadores e e-mail ✅
   2. editor de cursos e envio de vídeos
   3. plugins livres, temas e licenças
   4. módulos pagos, ligação ao SP.edu e o pacote pronto a instalar

## Sustentabilidade

O projeto deve poder pagar quem o mantém, sem deixar de ser aberto. O modelo previsto:

- **Núcleo aberto** sob AGPL-3.0: tudo o que um aluno ou uma escola precisa para ensinar e aprender.
- **Alojamento gerido:** instalação, atualizações, cópias de segurança e suporte para instituições que não querem gerir servidores.
- **Serviços:** implementação, migração a partir do Moodle, formação de formadores, personalização.
- **Licença comercial** para quem quiser integrar o código num produto fechado sem as obrigações da AGPL. Isto só é possível porque os contribuidores assinam um acordo de contribuição (CLA).
- **Módulos para instituições:** integração com sistemas académicos e de pagamento, SSO, relatórios avançados. As funcionalidades que servem os alunos (modo offline, acessibilidade) ficam sempre no núcleo aberto.
  São plugins `"edition": "pro"`, guardados num repositório privado e ativados com uma licença assinada. A lista do que nunca é pago está em [PLUGINS.md](PLUGINS.md#paid-modules).

O nome e o logótipo são marcas registadas. O código pode ser copiado; o nome não.

## Decisões em aberto

- ~~**Licença do código:** AGPL-3.0 com CLA~~ ✅ decidido. Falta rever o CLA com um advogado (lei aplicável: Angola).
- ~~**Licença do conteúdo dos cursos:** CC BY-SA 4.0~~ ✅ decidido.
- **Preços e forma de venda** dos módulos pagos e do alojamento.
- ~~**PHP ou Python:**~~ ✅ decidido (2026-12-14): o núcleo fica em PHP, para instalar em qualquer hospedagem partilhada. Python só em serviços opcionais, ligados por API, para quem tiver VPS. Ver [PLUGINS.md](PLUGINS.md#python-services).
- ~~**Nome do projeto:**~~ ✅ SP.learn. Falta o domínio.
- ~~**Framework:**~~ ✅ decidido (2027-01-02): o SP.learn passa para Laravel, para a segurança assentar em código já muito testado. A instalação continua a ser copiar os ficheiros e abrir `install/`: o pacote já leva o Laravel, por isso a escola não precisa do Composer. Pede PHP 8.3 ou mais recente.
