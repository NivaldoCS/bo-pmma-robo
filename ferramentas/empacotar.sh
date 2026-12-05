#!/usr/bin/env bash
# Gera dist/bo-pmma-robo.zip só com o que vai para a hospedagem (sem testes nem documentação).
set -euo pipefail
cd "$(dirname "$0")/.."
rm -rf dist && mkdir -p dist/bo-pmma-robo/src dist/bo-pmma-robo/dados
cp index.php .htaccess config.exemplo.php dist/bo-pmma-robo/
cp src/*.php dist/bo-pmma-robo/src/
cp dados/.htaccess dados/index.html dist/bo-pmma-robo/dados/
(cd dist/bo-pmma-robo && zip -qr ../bo-pmma-robo.zip . -x '.DS_Store')
rm -rf dist/bo-pmma-robo
echo "dist/bo-pmma-robo.zip"
