<?php
// @ Objetivo
// El bloque con los parches que tiene la base de datos, en la pantalla de copias de seguridad.
// @ Parametros (de CopiaSeguridad.php)
//      $versionBase -> Lo que devuelve prepararVersionBase().
?>
<div id="versionBase">
    <h3>Versión de la base</h3>
    <?php echo $versionBase['aviso']; ?>
    <p><strong>Versión:</strong> <?php echo htmlspecialchars($versionBase['version'], ENT_QUOTES); ?></p>
    <?php if ($versionBase['ultimo'] !== '') { ?>
        <p><strong>Último parche:</strong> <?php echo htmlspecialchars($versionBase['ultimo'], ENT_QUOTES); ?></p>
    <?php } ?>
    <?php foreach ($versionBase['listas'] as $lista) { ?>
        <p><strong><?php echo $lista['titulo']; ?></strong></p>
        <ul class="list-group">
            <?php foreach ($lista['parches'] as $parche) { ?>
                <li class="list-group-item"><?php echo htmlspecialchars($parche, ENT_QUOTES); ?></li>
            <?php } ?>
        </ul>
    <?php } ?>
</div>
