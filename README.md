# 🖥️ Painel GLPI (TV Mode)

Um painel leve, rápido e seguro para **monitorar tickets do GLPI em tempo real**, ideal para exibição em TVs, dashboards ou centros de suporte.  
Inclui autenticação nativa, controle de acesso por **perfil e entidade**, KPIs dinâmicos e alertas automáticos para novos tickets.

---

## ✨ Principais Funcionalidades

### 🔐 Autenticação e Acesso Seguro
- Login com as **mesmas credenciais do GLPI**.
- Suporte aos formatos de senha:
  - `bcrypt`, `argon2i`, `argon2id`
  - PHPass (`$P$` / `$H$`)
  - MD5 legado (casos antigos)
- Perfis autorizados por ID:
  - `3 = Admin`
  - `4 = Super-Admin`
  - `7 = Supervisor`
  - `6 = Technician`
- Controle granular por entidade:
  - Respeita `glpi_profiles_users.entities_id` e `is_recursive`
  - (0, recursivo=1) → acesso total
  - (E, recursivo=1) → entidade + descendentes
  - (E, recursivo=0) → apenas E

---

## 📊 Painel e Interface

- Design em **Bootstrap 5** + **Inter Font (Google Fonts)**
- Tema escuro, ideal para monitores e TVs
- Componentes:
  - **KPIs:** Abertos, Atribuídos, Pendentes e Solucionados
  - **Tendência diária:** comparação entre hoje e ontem
  - **Tabela de tickets:** últimos 50 tickets com status, técnico, solicitante, local e SLA
  - **Barra de progresso SLA:** verde (ok), laranja (alerta), vermelho (atrasado)
  - **Dropdown de Filiais/Entidades:** apenas entidades permitidas ao usuário

---

## 🔁 Atualização em Tempo Real

- Atualização automática a cada **5 segundos**
- **Popups e sons** quando há novos tickets (`status = New`)
- Sons localizados por idioma (`pt_br`, `es`, `en`)
- Botão **“Ligar som”** para habilitar áudio manualmente (autoplay policy)
- Sincronização automática de idioma e entidade por cookie

---

## 🌍 Idiomas e Internacionalização

- Idiomas disponíveis:
  - 🇧🇷 Português (`pt_br`)
  - 🇪🇸 Espanhol (`es`)
  - 🇺🇸 Inglês (`en`)
- Detecta idioma automaticamente via:
  - `?lang=`
  - cookie `lang`
  - cabeçalho `Accept-Language`
- Sons correspondentes por idioma (`/public/sounds/`)

---

## ⚙️ Estrutura do Projeto

```
/ (raiz)
├── index.php                # Painel principal
├── login.php                # Tela de login com autenticação GLPI
├── logout.php               # Logout de sessão
├── auth_check.php           # require_login() (controle de sessão)
├── config.php               # Configurações (DB, GLPI base URL)
├── api/
│   └── panel_data.php       # Endpoint JSON (dados em tempo real)
├── lib/
│   ├── db.php               # Conexão PDO
│   ├── helpers.php          # Sessão, idioma, sons, user_id
│   ├── entities.php         # Árvore de entidades e permissões
│   └── tickets.php          # KPIs e listagem de tickets
└── public/
    ├── css/styles.css       # Estilo do painel
    ├── js/app.js            # Lógica de atualização, popups e som
    └── sounds/
        ├── new_ticket.pt_br.mp3
        ├── new_ticket.es.mp3
        └── new_ticket.en.mp3
```

---

## ⚡ Fluxo de Funcionamento

1. **Login**  
   - Usuário insere login/senha (GLPI).
   - Sistema valida hash da senha no banco GLPI.
   - Verifica perfil autorizado (`3,4,6,7`).
2. **Permissões**  
   - Lê `glpi_profiles_users`.
   - Calcula escopo de entidades (recursivo ou direto).
3. **Interface**  
   - Exibe apenas as entidades permitidas no dropdown.
   - Mostra KPIs e tickets da entidade selecionada.
4. **Polling**  
   - `panel_data.php` atualiza KPIs e tickets a cada 5s.
   - Identifica tickets novos e emite som/alerta.

---

## 🧩 Instalação

### 1. Requisitos
- PHP **8.1+**
- Banco MySQL/MariaDB do GLPI
- Servidor Web (Apache/Nginx)

### 2. Configuração
Edite o arquivo `config.php`:
```php
$DB_HOST = '127.0.0.1';
$DB_NAME = 'glpi';
$DB_USER = 'glpi';
$DB_PASS = 'SENHA_DO_BANCO';
$DB_PORT = '3306';

// Caminho base do GLPI (ex.: '/glpi' se o GLPI estiver em subpasta)
$GLPI_BASE_URL = '';
```

### 3. Sons (opcional)
Coloque seus áudios em `public/sounds/`:
```
new_ticket.pt_br.mp3
new_ticket.es.mp3
new_ticket.en.mp3
```

### 4. Permissões no GLPI
- Perfis autorizados: `3,4,6,7`
- Configure corretamente `entities_id` e `is_recursive` para cada usuário.

---

## 🧾 API: `api/panel_data.php`

**Método:** `GET`

**Retorno (JSON):**
```json
{
  "counts": {"1":12,"2":5,"4":3,"5":2},
  "today_creados": 4,
  "trend": 25,
  "rows": [
    {
      "id": 531,
      "status": "new",
      "priority": "High",
      "name": "Impressora fora do ar",
      "due_date": "2025-10-23 15:20:00",
      "technician": "Carlos",
      "requester": "Ana Souza"
    }
  ],
  "new_ids_recent": [531],
  "sound_url": "/public/sounds/new_ticket.pt_br.mp3",
  "updated_at": "2025-10-23 16:30:05"
}
```

---

## 🧱 Segurança

- Validação de senha via `password_verify()`.
- Queries SQL sempre com `WHERE entities_id IN (...)` seguro.
- Sessão PHP padrão (`$_SESSION`) — sem token fixo.
- Nenhum dado sensível exposto no front-end.
- Cache desabilitado (`Cache-Control: no-store`).
- Cookies de idioma e entidade são **apenas preferências**, não dão acesso.

---

## 💡 Dicas Rápidas

- Clique no **ID do ticket** para abrir direto no GLPI.
- Use `?lang=es` ou `?lang=en` para mudar idioma.
- Clique em **Ligar som** se o navegador bloquear o áudio.
- O dropdown de Filial mostra apenas as entidades que o usuário pode ver.

---

## 🧭 Roadmap

- Preferências de idioma/entidade salvas por usuário  
- Filtros por técnico, status e categoria  
- Painel adicional por grupo/setor  
- Dashboard de SLA e tempo médio de solução  
- Modo claro/escuro automático  

---

## 🪪 Licença

Uso interno — livre para adaptação conforme sua organização.  
Baseado em **GLPI 10.x** e **PHP 8.1+**.

---

## 👩‍💻 Autor

Desenvolvido e otimizado por **Olivam C. Moraes**
