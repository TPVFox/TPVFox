<?php
// @ Objetivo
// El bloque con la versión instalada de TPVFox, en la pantalla de copias de seguridad.
// @ Parametros (de CopiaSeguridad.php)
//      $versionInstalada -> Lo que devuelve prepararVersionInstalada().
?>
<div id="versionTPVFox">
    <h3>Versión de TPVFox</h3>
    <?php foreach ($versionInstalada['avisos'] as $aviso) {
        echo $aviso;
    } ?>
    <p><strong>Versión:</strong> <?php echo htmlspecialchars($versionInstalada['version'], ENT_QUOTES); ?></p>
    <p><strong>Rama:</strong> <?php echo htmlspecialchars($versionInstalada['rama'], ENT_QUOTES); ?></p>
    <p><strong>Commit:</strong> <?php echo htmlspecialchars($versionInstalada['commit'], ENT_QUOTES); ?></p>
    <?php if ($versionInstalada['nota'] !== '') { ?>
        <p><?php echo $versionInstalada['nota']; ?></p>
    <?php } ?>
    <?php if (count($versionInstalada['ficheros']) > 0) { ?>
        <div class="panel panel-default">
            <div class="panel-heading">
                <h4 class="panel-title"><a data-toggle="collapse" href="#ficherosVersion"><?php echo $versionInstalada['tituloFicheros']; ?></a></h4>
            </div>
            <div id="ficherosVersion" class="panel-collapse collapse<?php echo $versionInstalada['claseFicheros']; ?>">
                <ul class="list-group">
                    <?php foreach ($versionInstalada['ficheros'] as $fichero) { ?>
                        <li class="list-group-item"><?php echo htmlspecialchars($fichero, ENT_QUOTES); ?></li>
                    <?php } ?>
                    <?php if ($versionInstalada['masFicheros'] > 0) { ?>
                        <li class="list-group-item">y <?php echo $versionInstalada['masFicheros']; ?> más</li>
                    <?php } ?>
                </ul>
            </div>
        </div>
    <?php } ?>
</div>
