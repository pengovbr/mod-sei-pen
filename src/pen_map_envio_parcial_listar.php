<?php

require_once DIR_SEI_WEB . '/SEI.php';

/**
 * Consulta os logs do estado do procedimento ao ser expedido
 */

session_start();

InfraDebug::getInstance()->setBolLigado(false);
InfraDebug::getInstance()->setBolDebugInfra(true);
InfraDebug::getInstance()->limpar();

$objPaginaSEI = PaginaSEI::getInstance();
$objSessaoSEI = SessaoSEI::getInstance();

$strProprioLink = 'controlador.php?acao='
  . $_GET['acao']
  . '&acao_origem='
  . $_GET['acao_origem']
  . '&acao_retorno='
  . $_GET['acao_retorno'];

try {
    $objSessaoSEI->validarLink();
    $objSessaoSEI->validarPermissao('pen_map_envio_parcial_listar');

    $objPenRestricaoEnvioComponentesDigitaisRN = new PenRestricaoEnvioComponentesDigitaisRN();

    //--------------------------------------------------------------------------
    // Ações
  if (array_key_exists('acao', $_GET)) {
      $arrParam = array_merge($_GET, $_POST);
    switch ($_GET['acao']) {
      case 'pen_map_envio_parcial_excluir':
        if (array_key_exists('hdnInfraItensSelecionados', $arrParam) && !empty($arrParam['hdnInfraItensSelecionados'])) {
            $objDTO = new PenRestricaoEnvioComponentesDigitaisDTO();
            $arrParam['hdnInfraItensSelecionados'] = explode(',', $arrParam['hdnInfraItensSelecionados']);
          if (is_array($arrParam['hdnInfraItensSelecionados'])) {
            foreach ($arrParam['hdnInfraItensSelecionados'] as $id) {
                $objDTO->setDblId($id);
                $objPenRestricaoEnvioComponentesDigitaisRN->excluir($objDTO);
            }
          } else {
              $objDTO->setDblId($arrParam['hdnInfraItensSelecionados']);
              $objPenRestricaoEnvioComponentesDigitaisRN->excluir($objDTO);
          }
            $objPaginaSEI->adicionarMensagem('Mapeamento excluído com sucesso.', InfraPagina::$TIPO_MSG_AVISO);
            header('Location: ' . SessaoSEI::getInstance()->assinarLink('controlador.php?acao=' . $_GET['acao_retorno'] . '&acao_origem=' . $_GET['acao_origem']));
            exit(0);
        } else {
            throw new InfraException('Módulo do Tramita: Nenhum registro foi selecionado para executar esta ação');
        }
      case 'pen_map_envio_parcial_listar':
          // Ação padrão desta tela
          break;
      default:
          throw new InfraException('Módulo do Tramita: Ação não permitida nesta tela');
    }
  }
    //--------------------------------------------------------------------------

    $strTitulo = 'Lista dos Mapeamentos de Envio Parcial';

    $strBotaoEspeciePadrao = "";

  if (SessaoSEI::getInstance()->verificarPermissao('pen_map_envio_parcial_atribuir')) {
      $bolPadraoNaoAtribuido = empty((new PenParametroRN())->getParametro("PEN_ESPECIE_DOCUMENTAL_PADRAO_ENVIO"));
      $strClassePendencia = ($bolPadraoNaoAtribuido) ? "pendencia" : "";
      $strAltPendencia = ($bolPadraoNaoAtribuido) ? "Pendente atribuição de espécie documental padrão para envio de processos" : "";
      $strBotaoEspeciePadrao = '<button type="button" accesskey="A" onclick="location.href=\'' . $objSessaoSEI->assinarLink('controlador.php?acao=pen_map_envio_parcial_padrao_atribuir&acao_origem=' . $_GET['acao'] . '&acao_retorno=' . $_GET['acao']) . '\'" id="btnAtribuirPadrao" title="' . $strAltPendencia . '" class="infraButton"><span class="' . $strClassePendencia . '"></span><span class="infraTeclaAtalho">A</span>tribuir Espécie Padrão</button>';
  }

    $arrComandos = [];
    $btnPesquisar = '<button type="button" accesskey="P" onclick="onClickBtnPesquisar();" id="btnPesquisar" value="Pesquisar" class="infraButton"><span class="infraTeclaAtalho">P</span>esquisar</button>';
    $btnNovo = '<button type="button" value="Novo" id="btnNovo" onclick="onClickBtnNovo()" class="infraButton"><span class="infraTeclaAtalho">N</span>ovo</button>';
    $btnExcluir = '<button type="button" id="btnExcluir" value="Excluir" onclick="onClickBtnExcluir()" class="infraButton"><span class="infraTeclaAtalho">E</span>xcluir</button>';
    $btnImprimir = '<button type="button" accesskey="I" id="btnImprimir" value="Imprimir" onclick="infraImprimirTabela();" class="infraButton"><span class="infraTeclaAtalho">I</span>mprimir</button>';

    $arrComandos = [$btnPesquisar, $strBotaoEspeciePadrao, $btnNovo, $btnExcluir, $btnImprimir];
    $arrComandosFinal = [$btnPesquisar, $btnNovo, $btnExcluir, $btnImprimir];

    $objPenRestricaoEnvioComponentesDigitaisDTO = new PenRestricaoEnvioComponentesDigitaisDTO();
    $objPenRestricaoEnvioComponentesDigitaisDTO->retTodos(true);
    $objPenRestricaoEnvioComponentesDigitaisDTO->setOrdDblId(InfraDTO::$TIPO_ORDENACAO_ASC);

  if (array_key_exists('nome_estrutura', $_POST) && ((!empty($_POST['nome_estrutura']) && $_POST['nome_estrutura'] !== 'null') || $_POST['nome_estrutura'] == "0")) {
      $objPenRestricaoEnvioComponentesDigitaisDTO->setStrStrEstrutura('%' . $_POST['nome_estrutura'] . '%', InfraDTO::$OPER_LIKE);
  }

  if (array_key_exists('nome_unidade', $_POST) && ((!empty($_POST['nome_unidade']) && $_POST['nome_unidade'] !== 'null') || $_POST['nome_unidade'] == "0")) {
      $objPenRestricaoEnvioComponentesDigitaisDTO->setStrStrUnidadePen('%' . $_POST['nome_unidade'] . '%', InfraDTO::$OPER_LIKE);
  }

    $objPaginaSEI->prepararOrdenacao(
        $objPenRestricaoEnvioComponentesDigitaisDTO,
        'Id',
        InfraDTO::$TIPO_ORDENACAO_ASC
    );
    $objPaginaSEI->prepararPaginacao($objPenRestricaoEnvioComponentesDigitaisDTO);

    $arrObjPenRestricaoEnvioComponentesDigitaisDTO = $objPenRestricaoEnvioComponentesDigitaisRN->listar(
        $objPenRestricaoEnvioComponentesDigitaisDTO
    );

    $objPaginaSEI->processarPaginacao($objPenRestricaoEnvioComponentesDigitaisDTO);
    $numRegistros = count($arrObjPenRestricaoEnvioComponentesDigitaisDTO);

  if (!empty($arrObjPenRestricaoEnvioComponentesDigitaisDTO)) {

      $strResultado = '';
      $strResultado .= '<table width="99%" class="infraTable">' . "\n";
      $strResultado .= '<caption class="infraCaption">'
      . $objPaginaSEI->gerarCaptionTabela('estados do processo', $numRegistros)
      . '</caption>';
      $strResultado .= '<tr>';
      $strResultado .= '<th class="infraTh" width="1%">' . $objPaginaSEI->getThCheck() . '</th>' . "\n";
      $strResultado .= '<th class="infraTh" width="18%">ID do Repositório</th>' . "\n";
      $strResultado .= '<th class="infraTh" width="18%">Nome do Repositório</th>' . "\n";
      $strResultado .= '<th class="infraTh" width="18%">ID da Unidade</th>' . "\n";
      $strResultado .= '<th class="infraTh" width="18%">Nome da Unidade</th>' . "\n";
      $strResultado .= '<th class="infraTh" width="18%">Aberto e Sincronizado</th>' . "\n";
      $strResultado .= '<th class="infraTh" width="14%">Ações</th>' . "\n";
      $strResultado .= '</tr>' . "\n";
      $strCssTr = '';

      // Contagem dos processos abertos de todos os destinos da página de uma vez, para não varrer os
      // trâmites uma vez por linha exibida
      $arrDestinos = [];
    foreach ($arrObjPenRestricaoEnvioComponentesDigitaisDTO as $objDestinoDTO) {
        $arrDestinos[] = [
        'repositorio' => $objDestinoDTO->getNumIdEstrutura(),
        'unidade' => $objDestinoDTO->getNumIdUnidadePen(),
        ];
    }

      $arrProcessosAbertos = $objPenRestricaoEnvioComponentesDigitaisRN->contarProcessosAbertosPorDestino($arrDestinos);

      $index = 0;
    foreach ($arrObjPenRestricaoEnvioComponentesDigitaisDTO as $objPenRestricaoEnvioComponentesDigitaisDTO) {

        $strCssTr = ($strCssTr == 'infraTrClara') ? 'infraTrEscura' : 'infraTrClara';

        $strChaveDestino = PenRestricaoEnvioComponentesDigitaisRN::montarChaveDestino(
            $objPenRestricaoEnvioComponentesDigitaisDTO->getNumIdEstrutura(),
            $objPenRestricaoEnvioComponentesDigitaisDTO->getNumIdUnidadePen()
        );
        $numProcessosAbertos = $arrProcessosAbertos[$strChaveDestino] ?? 0;
        $strResultado .= '<tr class="' . $strCssTr . '" data-processos-abertos="' . $numProcessosAbertos
        . '" data-unidade="' . PaginaSEI::tratarHTML($objPenRestricaoEnvioComponentesDigitaisDTO->getStrStrUnidadePen()) . '">';
        $strResultado .= '<td>'
        . $objPaginaSEI->getTrCheck(
            $index,
            $objPenRestricaoEnvioComponentesDigitaisDTO->getDblId(),
            ''
        ) . '</td>';

        $strResultado .= '<td style="text-align: center;">'
        . $objPenRestricaoEnvioComponentesDigitaisDTO->getNumIdEstrutura()
        . '</td>';
        $strResultado .= '<td style="text-align: center;">'
        . $objPenRestricaoEnvioComponentesDigitaisDTO->getStrStrEstrutura()
        . '</td>';

        $strResultado .= '<td style="text-align: center;">'
        . $objPenRestricaoEnvioComponentesDigitaisDTO->getNumIdUnidadePen()
        . '</td>';
      
        $strResultado .= '<td style="text-align: center;">'
        . $objPenRestricaoEnvioComponentesDigitaisDTO->getStrStrUnidadePen()
        . '</td>';

        $strResultado .= '<td style="text-align: center;">'
        . ($objPenRestricaoEnvioComponentesDigitaisDTO->getStrSinMultiplosOrgaos() == 'S' ? 'SIM' : 'NÃO')
        . '</td>';

        $strResultado .= '<td align="center">';

      if ($objSessaoSEI->verificarPermissao('pen_map_envio_parcial_atualizar')) {
        $strResultado .= '<a href="' . $objSessaoSEI->assinarLink(
        'controlador.php?acao=pen_map_envio_parcial_cadastrar&acao_origem='
        . $_GET['acao_origem'] . '&acao_retorno=' . $_GET['acao']
        . '&Id=' . $objPenRestricaoEnvioComponentesDigitaisDTO->getDblId()
        )
        . '"><img src=' . ProcessoEletronicoINT::getCaminhoIcone("imagens/alterar.gif")
        . ' title="Alterar Mapeamento" alt="Alterar Mapeamento" class="infraImg"></a>';
      }
      if ($objSessaoSEI->verificarPermissao('pen_map_envio_parcial_excluir')) {
        $strResultado .= '<a href="#" onclick="onCLickLinkDelete(\'' . $objSessaoSEI->assinarLink(
            'controlador.php?acao=pen_map_envio_parcial_excluir&acao_origem='
            . $_GET['acao_origem'] . '&acao_retorno='
            . $_GET['acao'] . '&hdnInfraItensSelecionados='
            . $objPenRestricaoEnvioComponentesDigitaisDTO->getDblId()
        )
          . '\', this)"><img src=' . ProcessoEletronicoINT::getCaminhoIcone("imagens/excluir.gif")
          . ' title="Excluir Mapeamento" alt="Excluir Mapeamento" class="infraImg"></a>';
      }

        $strResultado .= '</td>';
        $strResultado .= '</tr>' . "\n";

        $index++;
    }
      $strResultado .= '</table>';
  }
} catch (InfraException $e) {
    $objPaginaSEI->processarExcecao($e);
}

$objPaginaSEI->montarDocType();
$objPaginaSEI->abrirHtml();
$objPaginaSEI->abrirHead();
$objPaginaSEI->montarMeta();
$objPaginaSEI->montarTitle(':: ' . $objPaginaSEI->getStrNomeSistema() . ' - ' . $strTitulo . ' ::');
$objPaginaSEI->montarStyle();
?>
<style type="text/css">
  .input-label-first {
    position: absolute;
    left: 0%;
    top: 0%;
    width: 25%;
    color: #666 !important
  }

  .input-field-first {
    position: absolute;
    left: 0%;
    top: 50%;
    width: 25%
  }

  .input-label-second {
    position: absolute;
    left: 30%;
    top: 0%;
    width: 25%;
    color: #666 !important
  }

  .input-field-second {
    position: absolute;
    left: 30%;
    top: 50%;
    width: 25%;
  }

  .input-label-third {
    position: absolute;
    left: 0%;
    top: 40%;
    width: 25%;
    color: #666 !important
  }

  .input-field-third {
    position: absolute;
    left: 0%;
    top: 55%;
    width: 25%;
  }

  #btnAtribuirPadrao {
    position: relative;
  }

  #btnAtribuirPadrao .pendencia {
    position: absolute;
    top: -5px;
    right: -4px;
    padding: 5px 5px;
    border-radius: 50%;
    background: red;
    color: white;
  }
</style>
<?php $objPaginaSEI->montarJavaScript();
$acaoOrigem=$_GET['acao_origem']; ?>
<script type="text/javascript">
  var objAutoCompletarInteressadoRI1225 = null;

  function onClickBtnPesquisar() {
    document.getElementById('frmAcompanharEstadoProcesso').action =
      '<?php print $objSessaoSEI->assinarLink($strProprioLink); ?>';
    document.getElementById('frmAcompanharEstadoProcesso').submit();
  }

  function tratarEnter(ev) {
    var key = infraGetCodigoTecla(ev);
    if (key == 13) {
      onClickBtnPesquisar();
    }
    return true;
  }

  function montarAvisoProcessosAbertos(linhas) {
    var arrAvisos = [];
    linhas.each(function() {
      var linha = jQuery(this);
      if (parseInt(linha.attr('data-processos-abertos'), 10) > 0) {
        arrAvisos.push('A unidade de destino ' + linha.attr('data-unidade') + ' possui processo(s) aberto(s) tramitados com este sistema. Desabilitar o envio aberto de processos fará com que os novos processos sejam tramitados de forma fechada para esse destino.');
      }
    });
    return arrAvisos.join('\n\n');
  }

  function montarConfirmacaoExclusao(linhas, strPergunta) {
    var strAviso = montarAvisoProcessosAbertos(linhas);
    return strAviso == '' ? strPergunta : strAviso + '\n\n' + strPergunta;
  }

  function onCLickLinkDelete(url, link) {
    var row = jQuery(link).parents('tr:first');
    var strTipoDocumento = row.find('td:eq(4)').text();
    var strPergunta = 'Confirma a exclusão do mapeamento de envio parcial para "' + strTipoDocumento + '"?';

    if (confirm(montarConfirmacaoExclusao(row, strPergunta))) {
      window.location = url;
    }
  }

  function onClickBtnNovo() {
    window.location = '<?php echo
                        $objSessaoSEI->assinarLink(
                            'controlador.php?acao=pen_map_envio_parcial_cadastrar&acao_origem='
                            . $acaoOrigem
                            . '&acao_retorno='
                            . $acaoOrigem
                        );
                        ?>';
  }

  function onClickBtnExcluir() {

    try {
      var len = jQuery('input[name*=chkInfraItem]:checked').length;

      if (len > 0) {
        var linhas = jQuery('input[name*=chkInfraItem]:checked').closest('tr');
        var strPergunta = 'Confirma a exclusão de ' + len + ' mapeamento(s) ?';

        if (confirm(montarConfirmacaoExclusao(linhas, strPergunta))) {
          var form = jQuery('#frmAcompanharEstadoProcesso');
          form.attr('action', '<?php print $objSessaoSEI->assinarLink('controlador.php?acao=pen_map_envio_parcial_excluir&acao_origem=' . $acaoOrigem . '&acao_retorno=pen_map_envio_parcial_listar'); ?>');
          form.submit();
        }
      } else {
        alert('Selecione pelo menos um mapeamento para Excluir');
      }
    } catch (e) {
      alert('Erro : ' + e.message);
    }
  }
</script>
<?php
$objPaginaSEI->fecharHead();
$objPaginaSEI->abrirBody($strTitulo, 'onload="infraEfeitoTabelas();"');
$nomeEstrutura=$_POST['nome_estrutura'];
$nomeUnidade=$_POST['nome_unidade'];
?>
<form id="frmAcompanharEstadoProcesso" method="post" action="">

  <?php $objPaginaSEI->montarBarraComandosSuperior($arrComandos); ?>
  <?php $objPaginaSEI->abrirAreaDados('5em'); ?>

  <label for="nome_estrutura" class="infraLabelOpcional input-label-first">Nome do Repositório:</label>
  <input type="text" name="nome_estrutura" id="txtNomeEstrutura" class="infraText input-field-first" onkeyup="return tratarEnter(event)" value="<?php echo $nomeEstrutura; ?>" />

  <label for="nome_unidade" class="infraLabelOpcional input-label-second">Nome da Unidade:</label>
  <input type="text" name="nome_unidade" class="infraText input-field-second" onkeyup="return tratarEnter(event)" value="<?php echo $nomeUnidade; ?>" />

  <?php $objPaginaSEI->fecharAreaDados(); ?>

  <?php if ($numRegistros > 0) { ?>
        <?php $objPaginaSEI->montarAreaTabela($strResultado, $numRegistros); ?>
  <?php } ?>

  <input type="hidden" id="hdnErrosValidacao" name="hdnErrosValidacao" value="<?php echo $bolErrosValidacao ?>" />
  <?php $objPaginaSEI->montarBarraComandosSuperior($arrComandosFinal); ?>
</form>
<?php $objPaginaSEI->fecharBody(); ?>
<?php $objPaginaSEI->fecharHtml(); ?>