#!/usr/bin/env bash
# Gera os pacotes para a hospedagem (sem testes nem documentação):
#  dist/bo-pmma-robo.zip        instalação completa (pasta do subdomínio)
#  dist/atualizacao.zip         atualização: enviar para a pasta e abrir ?atualizar=TOKEN
#  dist/bo-pmma-robo-iphone.zip mesma coisa com os .htaccess como htaccess.txt (app Arquivos)
set -euo pipefail
cd "$(dirname "$0")/.."
rm -rf dist && mkdir -p dist/pkg
cp -r index.php .htaccess config.exemplo.php privacidade.html src lib modelos dist/pkg/
mkdir -p dist/pkg/dados && cp dados/.htaccess dados/index.html dist/pkg/dados/
(cd dist/pkg && zip -qr ../bo-pmma-robo.zip . -x '.DS_Store')
(cd dist/pkg && zip -qr ../atualizacao.zip index.php .htaccess privacidade.html config.exemplo.php src lib modelos)
mv dist/pkg/.htaccess dist/pkg/htaccess.txt && mv dist/pkg/dados/.htaccess dist/pkg/dados/htaccess.txt
(cd dist && mv pkg bo-pmma-robo && zip -qr bo-pmma-robo-iphone.zip bo-pmma-robo && rm -rf bo-pmma-robo)
ls -la dist
