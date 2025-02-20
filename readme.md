# WP MinIO Sync (Ciclo Unificado + Log)

O **WP MinIO Sync (Ciclo Unificado + Log)** é um plugin para WordPress que sincroniza mídias com um servidor MinIO (S3-compatível) de forma contínua e automática. Ele garante que os arquivos da pasta `uploads` estejam sincronizados entre o ambiente local e o bucket remoto, realizando upload quando o arquivo existe localmente mas não remotamente, e download quando o arquivo falta localmente, mas existe no bucket. Todas as operações são registradas em uma tabela customizada, e um contador de sincronizações é exibido na interface administrativa.

## Recursos

- **Sincronização em Lotes:** Processa 50 anexos por requisição AJAX (ciclo unificado).
- **Upload/Download Automático:** Sincroniza arquivos e seus tamanhos (no caso de imagens).
- **Teste de Conexão:** Verifica se as credenciais e a assinatura estão corretas.
- **Registro de Logs:** Cada operação (upload, download ou sem ação) é registrada no banco de dados.
- **Substituição de URL:** As URLs das mídias são ajustadas para apontar ao bucket do MinIO.
- **Exclusão Remota:** Ao remover uma mídia no WordPress, o plugin remove o arquivo correspondente do bucket.
- **Modo Debug:** Permite registrar mensagens detalhadas no `error_log` para auxiliar na depuração.

## Requisitos

- **WordPress:** Versão 5.0 ou superior.
- **PHP:** Versão 7.2 ou superior.
- **Servidor MinIO ou S3-Compatível:** Com as configurações de endpoint, bucket, região, access key e secret key.

## Instalação

1. Faça o download dos arquivos do plugin.
2. Extraia a pasta do plugin e copie o diretório `wp-minio-sync` para a pasta `wp-content/plugins/` do seu WordPress.
3. No painel administrativo do WordPress, acesse **Plugins** e ative o **WP MinIO Sync (Ciclo Unificado + Log)**.
4. Ao ativar, o plugin criará automaticamente a tabela de logs no banco de dados.

## Configuração

1. No painel administrativo do WordPress, clique no menu **MinIO Sync**.
2. Preencha os campos de configuração:
   - **Endpoint:** URL do servidor MinIO (ex.: `https://seu-minio.com:9000`).
   - **Bucket:** Nome do bucket.
   - **Região:** Região (ex.: `us-east-1`, `ses-mg-prod` etc.).
   - **Access Key:** Chave de acesso.
   - **Secret Key:** Chave secreta.
   - **Debug Log:** Se definido como "Sim", mensagens de log serão registradas no `error_log`.
3. Clique em **Salvar Alterações**.
4. Utilize o botão **Testar Conexão** para verificar se as configurações estão corretas.

## Uso

### Sincronização Manual

- **Sincronizar (Ciclo Unificado):** No painel de configurações, clique no botão **Sincronizar (Ciclo Unificado)** para iniciar o processo de sincronização dos anexos da pasta `uploads` com o bucket remoto. O plugin processará até 50 arquivos por requisição e exibirá o total de itens sincronizados.

### Upload Automático

- **Ao Enviar Mídias:** Quando uma nova imagem é enviada, o plugin automaticamente realiza o upload do arquivo principal e dos tamanhos gerados para o bucket, se ainda não existirem remotamente.

### Download Automático

- **Recuperação de Arquivos:** Se um arquivo estiver faltando no ambiente local, mas existir no bucket, o plugin fará o download do arquivo e dos tamanhos (caso seja uma imagem).

### Exclusão Remota

- **Remoção de Arquivos:** Ao excluir uma mídia no WordPress, o plugin também remove o arquivo correspondente do bucket do MinIO.

## Logs e Depuração

- Ative o **Debug Log** nas configurações para que mensagens detalhadas das operações sejam enviadas ao `error_log` do PHP. Isso pode ajudar na identificação e resolução de problemas.

## Contribuições

Contribuições e sugestões são bem-vindas! Caso encontre algum bug ou tenha ideias de melhoria, sinta-se à vontade para abrir uma issue ou enviar um pull request.

## Licença

Este plugin é distribuído sob a [Licença GPL](https://www.gnu.org/licenses/gpl-2.0.html).

## Autor

**Sergio Alexandre de Carvalho**
