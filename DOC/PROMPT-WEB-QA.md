# Prompt inicial de Web QA para agentes

Copie o bloco para a sessão e complete a última linha com a tarefa de QA.

```text
Use o navegador remoto do Lab para esta tarefa de QA no WordPress. O
Chromium roda no serviço web-qa, acessível em ws://web-qa:3000/ a partir
do DevContainer conectado à rede infra-network.

Use o MCP lab-browser se ele estiver configurado e disponível. Caso
contrário, use o cliente PHP da pasta web-qa/clients/php do repositório
do Lab. Se o Lab estiver em outro workspace, use o caminho da cópia
dessa pasta no projeto WordPress. O cliente roda com PHP CLI.

Comece abrindo a página de entrada e verificando o status e a captura:

php web-qa/clients/php/screenshot.php http://wordpress.lab.test/ web-qa-artifacts/wordpress-home.png

Adapte a URL ao domínio e à porta do Lab, se forem diferentes. Guarde
as evidências em web-qa-artifacts/ na raiz deste projeto. Para interagir
com a página via PHP, reutilize LabPlaywright.php com browser(), page(),
goto(), click(), fill() e screenshot(). Feche a conexão em finally.

Se a tarefa exigir autenticação, use uma sessão de teste autorizada.
Mantenha senhas, cookies e links de sessão fora do código, dos logs e
dos artefatos. Se faltar acesso, informe o ponto exato em que parou.

Ao terminar, relate as páginas verificadas, os resultados e os caminhos
das capturas.

Tarefa de QA: [descreva aqui o que verificar]
```
