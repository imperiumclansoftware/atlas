# Documentation d'intégration

La documentation d'intégration (Angular, PHP, web, Python, Node.js, C#, bureau, mobile) est une page web servie par
Atlas lui-même, publique, à l'adresse `/documentation/` du serveur. Ses exemples se règlent sur le serveur qui la sert.

Source : `frontend/public/documentation/` (`index.html` et `doc.js`, sans dépendance). Elle tourne sous la CSP de la
console : pas de script en ligne, pas d'`innerHTML` (Trusted Types). Dans `index.html`, le code des blocs
`<pre data-lang>` est échappé en HTML (`&lt;`, `&gt;`, `&amp;`).
