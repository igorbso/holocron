# Holocron

Planner pessoal (agenda, tarefas, projetos, listas, lifestyle e objetivos) em PHP + MySQL.

## Instalação
1. Crie o banco e importe `database/schema.sql`.
2. Copie `.env.example` para `.env` e preencha as credenciais.
3. Aponte o DocumentRoot do Apache para `public/` e dê ao usuário do Apache permissão de escrita em `storage/uploads/`.
4. Crie o usuário na tabela `users` (`password_hash` gerado com `password_hash()` do PHP).

Tema claro/escuro alternável pelo botão no topo.
