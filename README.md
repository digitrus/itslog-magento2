# ItsLog Shipping - Módulo Magento 2

Módulo de cálculo de frete para Magento 2 integrado com a API [ItsLog](https://www.itslog.com.br).

## Instalação via Composer

```bash
composer require digitrus/module-itslog-shipping
php bin/magento setup:upgrade
php bin/magento cache:clean
```

### Instalação manual

1. Copie os arquivos para `app/code/Digitrus/ItslogShipping/`
2. Execute:

```bash
php bin/magento setup:upgrade
php bin/magento cache:clean
```

## Configuração

1. No admin, acesse **Lojas > Configuração > Vendas > Métodos de Envio**
2. Abra a seção **ItsLog Frete**
3. Preencha:
   - **Ativado**: Sim
   - **API Token**: Cole o token gerado no [painel ItsLog](https://www.itslog.com.br/dashboard/api-keys) em Configurações > API Keys
4. Salve e limpe o cache

## Como funciona

- No checkout, quando o cliente informa o CEP, o módulo consulta a API da ItsLog
- A API retorna a transportadora, preço e prazo de entrega com base nas tabelas configuradas no painel ItsLog
- O resultado aparece como opção de envio: ex. **"Rodonaves - 2 a 5 dias úteis" R$ 106,00**
- Regras de frete grátis do Magento são respeitadas automaticamente

## Requisitos

- Magento 2.4+
- PHP 8.1+
- Conta ativa no [ItsLog](https://www.itslog.com.br) com API Key gerada
