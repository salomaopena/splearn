# Sem internet e poupança de dados

> **English summary.** The platform is an installable web app (PWA): `manifest.php` describes it and `sw.js`, a service worker, keeps it working with a weak or no connection. Pages are network-first with a 6-second timeout, then the copy from the last visit, then `offline.html`. A student can press **Save for offline** on a lesson: the video, captions and poster go into the `sp-media` cache and play from the device, seeking included. Progress, notes and player settings made offline wait in a queue in `localStorage` and are sent when the connection comes back. The **data saver** (cookie `sp_save_data`, or the browser's `Save-Data` header) stops videos from preloading and skips web fonts. Everything is cleared when the user signs out. The service worker only runs over HTTPS (or on `localhost`).

## O que o aluno vê

- **Instalar:** no telemóvel, o navegador oferece "Adicionar ao ecrã principal". A página **Neste aparelho** (menu ☰) tem também um botão para instalar, quando o navegador o permite.
- **Guardar uma aula:** por baixo do vídeo há o botão **Guardar para ver sem rede**, com o tamanho do vídeo quando se sabe (por exemplo "1,1 MB"). Vídeos com mais de 50 MB pedem confirmação.
- **Guardar o módulo todo:** o botão ao lado guarda todas as aulas do módulo, uma de cada vez. Um vídeo usado em várias aulas só é descarregado uma vez, e só é apagado quando nenhuma aula guardada precisa dele.
- **Vídeos do YouTube:** não se podem guardar no aparelho. Nessas aulas o botão não aparece, e ao guardar o módulo ficam de fora.
- **Sem rede:** aparece uma faixa no topo. As aulas guardadas abrem e tocam normalmente; as outras páginas mostram a última cópia vista ou a página `offline.html`, que lista as aulas guardadas.
- **Progresso sem rede:** a posição no vídeo, as aulas concluídas, as notas e as preferências do leitor ficam numa fila. Quando a ligação volta, a fila é enviada sozinha; também se pode enviar em **Neste aparelho → Enviar agora**.
- **Neste aparelho** (`pages/offline.php`): poupança de dados, aulas guardadas (apagar uma ou todas), espaço usado e livre, e o progresso que falta enviar.

## Só áudio e só texto

Cada aula pode ser vista como **vídeo**, **só áudio** (quando o curso tem o ficheiro `audio`) ou **só texto** (a transcrição feita a partir das legendas). A escolha fica no cookie `sp_media` e muda também o que se guarda para ver sem rede. Ver [COURSES.md](COURSES.md#só-áudio-e-só-texto).

## Poupança de dados

Liga-se de duas formas:

1. o aluno ativa **Poupar dados neste aparelho** (cookie `sp_save_data=1`, válido por um ano);
2. o navegador pede-o sozinho (cabeçalho `Save-Data: on`, por exemplo no modo "Poupança de dados" do Chrome para Android).

Com a poupança ligada, os vídeos têm `preload="none"` (só carregam quando o aluno carrega em reproduzir) e as páginas usam as letras do sistema, sem descarregar fontes. No PHP, `save_data()` (em `includes/helpers.php`) diz se está ligada; no HTML, `<html>` tem o atributo `data-save-data`.

## Como funciona

| Ficheiro | Papel |
|---|---|
| `manifest.php` | Manifesto da aplicação (nome, cores, ícones, página inicial), na língua do utilizador |
| `sw.js` | Service worker; tem de ficar na raiz para controlar todo o site |
| `offline.html` | Página mostrada quando não há rede nem cópia guardada; não depende de PHP |
| `assets/js/app.js` | Regista o service worker, a fila (`SP.queue`, `SP.flush`), a faixa "sem ligação" e a limpeza ao sair |
| `assets/js/player.js` | Botão **Guardar para ver sem rede**; põe na fila o que falha por falta de rede |
| `pages/offline.php` | Página **Neste aparelho** |

Caches do navegador:

| Cache | Conteúdo | Estratégia |
|---|---|---|
| `sp-static-v1` | CSS, JS, ícones, fontes, Bootstrap | serve da cache e atualiza em segundo plano |
| `sp-pages` | Páginas visitadas (até 80) | rede primeiro (6 s), depois a cópia guardada |
| `sp-saved` | Páginas das aulas guardadas | nunca são cortadas; usadas antes de `sp-pages` quando não há rede, e atualizadas quando a página abre com rede |
| `sp-media` | Vídeos, legendas e imagens das aulas guardadas | só da cache; responde a pedidos `Range` para se poder saltar no vídeo |

Não são guardadas as páginas de entrada (`auth/`), a API (`api/`) nem as exportações (`?export=`). A lista está em `PRIVATE`, no `sw.js`, e inclui os endereços da versão em Laravel, que usa os mesmos ficheiros.

**Privacidade.** Tudo fica só no navegador do aluno. Ao sair da conta, `app.js` apaga a fila, a lista de aulas guardadas e as caches `sp-pages` e `sp-media`. Num computador partilhado, o aluno deve sair sempre da conta.

**Vídeos noutros servidores.** Um vídeo alojado noutro domínio só se guarda por completo se esse servidor permitir CORS. Sem CORS, o navegador guarda uma resposta "opaca", que toca mas não permite saltar no vídeo nem saber o tamanho. Para o modo offline funcionar bem, aloja os vídeos no teu servidor ou num serviço com CORS.

## Para quem desenvolve

- **HTTPS é obrigatório** em produção: os navegadores só ativam service workers em `https://` ou em `localhost`.
- **Mudar ficheiros estáticos:** `asset_url()` acrescenta `?v=` com a data do ficheiro, por isso CSS e JS novos são pedidos sozinhos. Se mudares a lista de ficheiros pré-guardados em `sw.js`, sobe `VERSION` (por exemplo `v2`) para apagar a cache antiga.
- **Guardar aulas a partir de outro código:** `SP.offline.save({key, url, title, course, urls})`, `SP.offline.remove(key)`, `SP.offline.list()` e `SP.offline.clear()`, em `assets/js/app.js`.
- **Pôr outras chamadas na fila:** em JavaScript, `SP.queue(url, body)` guarda um pedido POST (JSON com `csrf`) para enviar mais tarde; `SP.flush()` envia a fila. Uma resposta 4xx tira o pedido da fila (não adianta repetir). Na versão em Laravel, cada pedido fica ligado a quem o fez: se a sessão acabar, espera que a mesma pessoa volte a entrar e nunca é enviado em nome de outra; um erro de rede deixa-o lá. Quando a fila é enviada, a página recebe o evento `sp:synced`.
- **Testar:** nas ferramentas do programador do Edge ou do Chrome, separador **Application** → *Service workers* e *Cache storage*; em **Network**, escolhe *Offline* para simular a falta de rede. Atenção: em testes automáticos por CDP, cortar a rede só à página não a corta ao service worker; é preciso ligar também ao alvo `service_worker`. `php tools/smoke.php` verifica que o manifesto, o `sw.js` e o `offline.html` são servidos.

## Ainda por fazer

- **modo escola:** um servidor na rede local que serve os vídeos sem gastar internet.
