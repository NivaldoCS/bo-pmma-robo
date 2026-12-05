#!/usr/bin/env bash
# Gera dist/bo-pmma-robo.zip só com o que vai para a hospedagem (sem testes nem documentação).
set -euo pipefail
cd "$(dirname "$0")/.."
rm -rf dist && mkdir -p dist/bo-pmma-robo/src dist/bo-pmma-robo/dados
cp index.php .htaccess config.exemplo.php privacidade.html dist/bo-pmma-robo/
cp src/*.php dist/bo-pmma-robo/src/
cp dados/.htaccess dados/index.html dist/bo-pmma-robo/dados/
(cd dist/bo-pmma-robo && zip -qr ../bo-pmma-robo.zip . -x '.DS_Store')
rm -rf dist/bo-pmma-robo
echo "dist/bo-pmma-robo.zip"

# Versão para enviar arquivo por arquivo pelo iPhone: o app Arquivos esconde nomes que começam com ponto,
# então os .htaccess vão como htaccess.txt (renomear para .htaccess depois de enviar).
mkdir -p dist/iphone/bo-pmma-robo/src dist/iphone/bo-pmma-robo/dados
cp index.php config.exemplo.php privacidade.html dist/iphone/bo-pmma-robo/
cp .htaccess dist/iphone/bo-pmma-robo/htaccess.txt
cp src/*.php dist/iphone/bo-pmma-robo/src/
cp dados/.htaccess dist/iphone/bo-pmma-robo/dados/htaccess.txt
(cd dist/iphone && zip -qr ../bo-pmma-robo-iphone.zip bo-pmma-robo)
rm -rf dist/iphone
echo "dist/bo-pmma-robo-iphone.zip"
