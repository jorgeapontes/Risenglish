# Risenglish: escola de inglês online

Plataforma da escola Risenglish (https://risenglish.com.br): site institucional e área logada
para admin, professores, alunos e master (monitoramento).

## O que tem

- **Admin:** usuários (com anexos), turmas, pagamentos, leads, recursos úteis, agendas, acessos e personalização da página inicial.
- **Professor:** agenda (calendário com arrastar e soltar), aulas, conteúdos (grupos, temas, subpastas e arquivos), presença e anotações com os alunos.
- **Aluno:** aulas, materiais (PDF com marca d'água), anotações por aula, caderno, notificações e recomendações.
- **Master:** saúde do sistema, admins, auditoria, segurança, erros, backups e LGPD.

## Requisitos

- PHP **8.0 ou superior** (produção usa 8.2), com as extensões `pdo_mysql`, `mbstring`, `fileinfo`, `gd` e `zlib`.
- MariaDB **10.10+** (produção usa 12.3) ou MySQL 8. Em versões mais antigas, veja a observação sobre collation abaixo.
- Apache com `mod_rewrite` e `mod_headers` (o `.htaccess` da raiz tira o `.php` das URLs e define os cabeçalhos de segurança/CSP).
- **Não usa Composer.** O PHPMailer já está incluído em `public_html/vendor/PHPMailer`.
- Bootstrap, Font Awesome, FullCalendar, jQuery e PDF.js vêm de CDN (jsDelivr, cdnjs e code.jquery.com).

## Estrutura

```
public_html/          raiz do site (é o que vai para o servidor)
  index.php           página inicial
  p/                  área logada: admin/, professor/, aluno/, master/ e includes/
  p/includes/         conexão, sessão, funções comuns, e-mail, auditoria, uploads, backup e cron
  p/uploads/          materiais e anexos (fora do git; acesso direto bloqueado por .htaccess)
  uploads/            fotos de perfil e imagens da página inicial (fora do git)
database/schema.sql   estrutura do banco, sem dados
privado/              (só no servidor, fora do public_html) backups do banco e log de erros
```

## Rodando localmente (XAMPP)

1. Clone o repositório em `C:\xampp\htdocs\Risenglish` e inicie Apache e MySQL.
2. Crie o banco e importe a estrutura. O MariaDB do XAMPP é anterior à 10.10, então troque a collation:
   ```
   mysql -u root -e "CREATE DATABASE risenglish CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"
   sed 's/utf8mb4_uca1400_ai_ci/utf8mb4_unicode_ci/g' database/schema.sql | mysql -u root risenglish
   ```
3. Crie um usuário admin (a senha é gravada com `password_hash`):
   ```
   php -r "echo password_hash('SUA_SENHA', PASSWORD_DEFAULT);"
   mysql -u root risenglish -e "INSERT INTO usuarios (nome, email, senha, tipo_usuario) VALUES ('Admin', 'admin@exemplo.com', '<hash>', 'admin')"
   ```
4. Copie `public_html/.env.example` para `public_html/.env` e preencha (veja abaixo).
5. Acesse http://localhost/Risenglish/public_html/ e a área logada em http://localhost/Risenglish/public_html/p/login.

No ambiente local (`localhost`/`127.0.0.1`) o `.htaccess` não força HTTPS nem bloqueia as imagens.

## Arquivo .env

Fica em `public_html/.env` (nunca vai para o git). Chaves usadas:

| Chave | Para quê |
|---|---|
| `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME` | conexão com o banco |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_SECURE`, `SMTP_FROM`, `SMTP_FROM_NAME` | envio de e-mails (esqueci a senha, alertas do cron) |
| `APP_URL` | endereço público usado nos links dos e-mails (ex.: `https://risenglish.com.br`; no local, `http://localhost/Risenglish/public_html`). Se faltar, usa `https://risenglish.com.br`. |
| `APP_TIMEZONE` | opcional, padrão `America/Sao_Paulo` |

## Cron (manutenção diária)

Configurado no painel da Hostinger:

```
php /home/u569225384/domains/risenglish.com.br/public_html/p/includes/limpar_logs.php --apagar-orfaos
```

Limpa logs e tabelas temporárias (acessos, tentativas de login, pedidos de "esqueci a senha",
notificações lidas antigas, tokens vencidos), cuida dos arquivos órfãos, faz o backup semanal do
banco em `privado/backups`, gira o log de erros e manda alerta/resumo por e-mail. Detalhes no
cabeçalho de `p/includes/limpar_logs.php`. Opções extras: `--backup-agora` e `--resumo-semanal`.

## Banco de dados

- `database/schema.sql` tem só a estrutura (gerada de produção com `mysqldump --no-data`), sem nenhum dado.
  Não tem `DROP TABLE`: importar num banco que já tem as tabelas falha em vez de apagar dados.
- As páginas não criam mais tabelas sozinhas: mudanças de estrutura devem entrar no `schema.sql`
  e ser aplicadas no banco de produção à mão.
- Dumps com dados (`*.sql`) são ignorados pelo git.
