<div align="center">

# ⚡ Voltix

### Plataforma web de gestão de stocks para material elétrico

*Controlo de inventário, movimentos, encomendas a fornecedores e a clientes, tudo num só sítio.*

![PHP](https://img.shields.io/badge/PHP-8.1-777BB4?logo=php&logoColor=white)
![MariaDB](https://img.shields.io/badge/MariaDB-10.6-003545?logo=mariadb&logoColor=white)
![Apache](https://img.shields.io/badge/Apache-2.4-D22128?logo=apache&logoColor=white)
![HTML5](https://img.shields.io/badge/HTML5-E34F26?logo=html5&logoColor=white)
![CSS3](https://img.shields.io/badge/CSS3-1572B6?logo=css3&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?logo=javascript&logoColor=black)

**Projeto académico · Mestrado em Engenharia Eletrotécnica e de Computadores · ISEP**
Ramo de Sistemas de Planeamento Industrial · Unidade curricular de MODSI

</div>

---

## 📖 Sobre o projeto

O **Voltix** é uma aplicação web que resolve um problema comum em empresas fornecedoras de material elétrico: o stock vive em folhas de cálculo e em mensagens soltas, sem histórico nem avisos.

A plataforma centraliza o **inventário por armazém e zona**, regista cada **entrada, saída e transferência**, **avisa quando um produto chega ao stock mínimo** e trata das **encomendas a fornecedores e de clientes**, com documentos em PDF e emails automáticos.

## ✨ Funcionalidades

| Área | O que permite |
|---|---|
| 📦 **Produtos e inventário** | Catálogo com fotos, categorias, fornecedor, preço de venda, margem, stock mínimo, código de barras e etiquetas |
| 🔄 **Movimentos de stock** | Entradas, saídas e transferências entre zonas, com motivo, fornecedor e histórico filtrável (exportação CSV) |
| 🏭 **Armazéns e zonas** | Vários armazéns, cada um com as suas zonas de arrumação e o stock por localização |
| 📋 **Contagens** | Contagem física de inventário e acerto de diferenças |
| 🚚 **Encomendas a fornecedor** | Reposição sugerida, envio por email com nota de encomenda em PDF, receção que dá entrada em stock |
| 🧾 **Encomendas de clientes** | Nota de encomenda e guia de transporte em PDF, estados do pedido e expedição |
| 🔔 **Alertas** | Email automático quando um produto atinge o stock mínimo |
| 💬 **Contactos e chat** | Comunicação interna entre utilizadores |
| 👥 **Utilizadores e perfis** | Três perfis com permissões distintas (ver abaixo) |
| 🕵️ **Auditoria** | Registo de quem fez o quê, quando e de que IP, incluindo *logins* falhados |
| 🌙 **Modo claro/escuro** | Alternância com preferência guardada no navegador |
| 🔑 **Recuperação de password** | Ligação por email, válida 1 hora e de uso único |

## 👥 Perfis e permissões

| Funcionalidade | 🧑‍🏭 Armazém | 🧑‍💼 Gestor | 🛡️ Administrador |
|---|:---:|:---:|:---:|
| Consultar dashboard, inventário e encomendas | ✅ | ✅ | ✅ |
| Registar movimentos de stock | ✅ | ✅ | ✅ |
| Pedir material a fornecedor e avisar chegada | ✅ | ✅ | ✅ |
| Criar e editar produtos, empresas e armazéns | ❌ | ✅ | ✅ |
| Criar, enviar e receber encomendas | ❌ | ✅ | ✅ |
| Contagens e exportações | ❌ | ✅ | ✅ |
| Gerir utilizadores | ❌ | ❌ | ✅ |
| Consultar a auditoria | ❌ | ❌ | ✅ |

> O administrador pode tudo. O gestor pode tudo menos a administração (utilizadores e auditoria).

## 🛠️ Tecnologias

- **Back-end:** PHP 8.1 (sem *framework*), PDO com *prepared statements*
- **Base de dados:** MariaDB 10.6
- **Front-end:** HTML5, CSS3 e JavaScript (sem bibliotecas externas)
- **Servidor:** Apache 2.4
- **Email:** cliente SMTP próprio em PHP (STARTTLS, Gmail)
- **PDF:** gerador próprio em PHP (notas de encomenda e guias de transporte)

## 🔒 Segurança

- *Passwords* guardadas com **bcrypt** (`password_hash` / `password_verify`)
- **Consultas preparadas** (PDO) em toda a aplicação, contra injeção de SQL
- **Token CSRF** em todos os formulários
- Controlo de acessos por perfil **no servidor** (`require_login` / `require_role`), não apenas no menu
- `session_regenerate_id` ao iniciar sessão
- Tokens de recuperação guardados como **hash SHA-256**, com validade e uso único
- Movimentos de stock em **transação** com `FOR UPDATE`, sem stock negativo nem acessos concorrentes
- **Auditoria** de todas as operações relevantes

## 🗂️ Estrutura

```
voltix/
├── index.php              # Dashboard
├── login.php  logout.php  # Autenticação
├── recuperar.php          # Recuperação de password
├── redefinir.php
├── produtos.php           # Inventário e produtos
├── movimentos.php         # Entradas, saídas, transferências
├── encomendas*.php        # Encomendas a fornecedor e a clientes
├── armazens.php           # Armazéns e zonas
├── utilizadores.php       # Gestão de acessos (admin)
├── auditoria.php          # Registo de auditoria (admin)
├── includes/              # Bootstrap, cabeçalho, rodapé, PDF
├── assets/                # CSS, JavaScript e imagens
├── sql/                   # Esquema e migrações da base de dados
└── uploads/               # Fotos e fichas técnicas
```

## 🗄️ Base de dados

17 tabelas, entre as quais `produtos`, `armazens`, `zonas`, `stock_local`, `movimentos`, `encomendas`, `encomenda_linhas`, `encomendas_clientes`, `empresas`, `utilizadores`, `reset_passwords` e `auditoria`.
O stock é guardado em dois níveis: o total em `produtos.stock_atual` e o detalhe por zona em `stock_local`.

## 🚀 Instalação

**Requisitos:** Apache, PHP 8.1+ (com `pdo_mysql`) e MariaDB/MySQL.

```bash
# 1. Copiar o projeto para a pasta do Apache
git clone https://github.com/therealteixeira/14_Gest-oDeStock_MODSI.git
sudo cp -r 14_Gest-oDeStock_MODSI /var/www/html/stocks

# 2. Criar a base de dados e o utilizador
sudo mysql -e "CREATE DATABASE stocks CHARACTER SET utf8mb4;
               CREATE USER 'aluno'@'localhost' IDENTIFIED BY 'teste';
               GRANT ALL ON stocks.* TO 'aluno'@'localhost';"

# 3. Importar o esquema
sudo mysql stocks < sql/schema.sql
```

4. Ajustar as credenciais da base de dados em `config.php` (se necessário).
5. Abrir **`http://localhost/stocks/instalar.php`** uma única vez, para criar as contas iniciais, e depois **apagar o `instalar.php`**.
6. Entrar em **`http://localhost/stocks/login.php`**.

### ✉️ Envio de emails (opcional)

Copiar `config_email.exemplo.php` para `config_email.php` e preencher com uma conta Gmail e a respetiva *palavra-passe de aplicação*. Sem isto, a aplicação funciona normalmente, mas não envia emails.

## 🖼️ Ecrãs

| Login | Dashboard |
|:---:|:---:|
| *(adicionar captura)* | *(adicionar captura)* |

> Capturas de ecrã em `docs/` (por exemplo, `docs/login.png`) e depois referenciadas aqui com `![Login](docs/login.png)`.

## 🔭 Trabalho futuro

- Leitura de códigos de barras por câmara
- Previsão de reposição com base no histórico de saídas
- API REST para integração com outros sistemas
- Aplicação móvel para o armazém

## 👤 Autor

**Tiago Teixeira**
Mestrado em Engenharia Eletrotécnica e de Computadores, ISEP

---

<div align="center">
<sub>Projeto desenvolvido para fins académicos · ISEP · 2026</sub>
</div>
