# Code exercises

HTML/CSS, JavaScript and Python exercises that students solve in the browser. Community plugin.

**Resumo (PT):** o formador escreve o enunciado, o código inicial e os testes (um por linha). O aluno escreve, executa e entrega no navegador. O código nunca corre no servidor, por isso funciona em qualquer hospedagem PHP. É para praticar: não conta para a nota nem para o certificado.

## Install

```
php tools/plugins.php enable exercises
```

Teachers get an **Exercises** tab in the course; a lesson with linked exercises also gets an "Exercises" tab under the video.

## Writing tests

One per line:

| Form | Passes when |
|---|---|
| `Name :: expression` | the expression is `true` after the student's code ran |
| `Name => text` | the program printed exactly `text` (`\n` for new lines; JavaScript and Python) |
| `# comment` | ignored |

HTML/CSS expressions can use `$(sel)`, `$$(sel)`, `text(sel)`, `css(sel, property)`, `attr(sel, name)`, `count(sel)`:

```
Red title :: css('h1', 'color') === 'rgb(255, 0, 0)'
```

"Test with the solution" in the editor runs the tests before saving.

## Exam mode

A checkbox on each exercise. The student first sees the rules and presses **Start the exam**; only then come the statement and the editor. While it lasts:

- pasting and dragging text into the editor and the explanation are blocked;
- the server records the start time, blocked paste attempts, times the page lost focus and characters typed;
- to submit, the student must explain the code (30 to 2000 characters);
- the solution is never shown.

The teacher sees these signals and the explanation in **Results**. **They are hints, not proof**: all but the start time come from the student's browser, and nothing stops copying by hand from a phone or asking a colleague. Do not punish a student on a signal alone; ask them to explain the code. Tell students what is recorded (the start screen does).

## Where the code runs

- JavaScript: a Web Worker inside a sandboxed iframe (opaque origin: no cookies, no page, no storage), stopped after 3 s.
- Python: [Pyodide](https://pyodide.org) 0.27.7 in the same kind of worker, stopped after 10 s. It is loaded from `cdn.jsdelivr.net` the first time, so **Python exercises need internet access**; `input()` raises `EOFError`; only the standard library is loaded.
- HTML/CSS: a sandboxed preview iframe.

If you add a Content-Security-Policy to the site, it must allow `blob:` workers, `srcdoc` iframes with inline scripts, and `cdn.jsdelivr.net`.

## Limits of this design

The browser reports which tests passed, so a student who wants to can fake a result. That is acceptable for practice. Graded exams need the code to run on a server you control, in an isolated sandbox: that is a separate grading service called through an API, not part of this plugin (and not something to do on shared hosting).

The tests (and therefore the conditions) are sent to the browser. The solution is only sent after the student passes.

## Data and events

Tables `exercises_items`, `exercises_submissions` and `exercises_exam` (exam mode counters). Permission `exercises.manage` (teacher). Submissions: at most 40 per user every 10 minutes, 64 KB each.

Event `exercise.passed` (`user_id`, `course`, `exercise`), the first time a student passes an exercise.
