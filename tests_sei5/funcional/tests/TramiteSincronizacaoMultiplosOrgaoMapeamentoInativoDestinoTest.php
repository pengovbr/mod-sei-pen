<?php

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;

/**
 * CT-08 de #1100 / #1304: mensagem e icone com Mapeamento de Envio Parcial inativo no destino.
 *
 * Pre-condicao: processo aberto no orgao B (recebido do orgao A em multiplos orgaos);
 * o mapeamento do orgao B para a unidade do orgao A e desativado e excluido.
 *
 * Esperado no orgao B:
 *   - icone "Sincronizar Processo" oculto na tela do processo;
 *   - botao Enviar oculto no Envio Externo;
 *   - critica em vermelho citando protocolo, unidade de origem e o Mapeamento de Envio Parcial.
 *
 * Execution Groups
 * #[Group('execute_alone_group4')]
 */
#[Group('execute_alone_group4')]
class TramiteSincronizacaoMultiplosOrgaoMapeamentoInativoDestinoTest extends FixtureCenarioBaseTestCase
{
  public static $remetente;
  public static $destinatario;
  public static $processoTeste;
  public static $documentoTeste;
  public static $protocoloTeste;
  public static $arrIdMapEnvioParcialOrgaoA = [];
  public static $arrIdMapEnvioParcialOrgaoB = [];

  public static function setUpBeforeClass(): void
  {
    parent::setUpBeforeClass();
    self::$arrIdMapEnvioParcialOrgaoA = [];
    self::$arrIdMapEnvioParcialOrgaoB = [];
  }

  public function setUp(): void
  {
    parent::setUp();
    self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
    self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);
  }

  /**
   * Cria processo com documento externo via fixture, com mapeamento ativo nos dois orgaos,
   * e tramita do orgao A para o orgao B.
   */
  public function test_criar_processo_com_mapeamento_ativo_e_tramitar(): void
  {
    $this->criarCenarioMapeamentoAtivo();

    self::$processoTeste = $this->gerarDadosProcessoTeste(self::$remetente);
    self::$protocoloTeste = $this->cadastrarProcessoFixture(self::$processoTeste);

    self::$documentoTeste = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_A.pdf');
    $this->cadastrarDocumentoExternoFixture(self::$documentoTeste, self::$protocoloTeste->getDblIdProtocolo());

    $this->acessarSistema(
      self::$remetente['URL'],
      self::$remetente['SIGLA_UNIDADE'],
      self::$remetente['LOGIN'],
      self::$remetente['SENHA']
    );

    $this->abrirProcesso(self::$protocoloTeste->getStrProtocoloFormatado());
    $this->tramitarProcessoExternamente(
      self::$protocoloTeste->getStrProtocoloFormatado(),
      self::$destinatario['REP_ESTRUTURAS'],
      self::$destinatario['NOME_UNIDADE'],
      self::$destinatario['SIGLA_UNIDADE_HIERARQUIA'],
      false,
      null,
      PEN_WAIT_TIMEOUT,
      true
    );

    if (DESATIVAR_AGENDAMENTO == 'true') {
      // Equivalente ao: make tramitar-pendencias-simples, apos clicar no botao enviar (para orgao externo)
      $this->executarTramitarPendenciasSimples();
    }
    $this->sairSistema();
  }

  /**
   * No orgao B: desativa o Mapeamento de Envio Parcial (sinMultiplosOrgaos) e exclui o mapeamento.
   */
  #[Depends('test_criar_processo_com_mapeamento_ativo_e_tramitar')]
  public function test_destino_desativa_envio_parcial_e_exclui_mapeamento(): void
  {
    $this->acessarSistema(
      self::$destinatario['URL'],
      self::$destinatario['SIGLA_UNIDADE'],
      self::$destinatario['LOGIN'],
      self::$destinatario['SENHA']
    );

    // Desativa a opcao de multiplos orgaos no mapeamento da unidade de origem.
    $this->paginaEnvioParcialListar->navegarEnvioParcialListar();
    $this->paginaCadastroMapEnvioCompDigitais->editar();
    $arrEstado = $this->paginaCadastroMapEnvioCompDigitais->estadoCheckboxMultiplosOrgaos();
    if ($arrEstado['presente'] && $arrEstado['visivel'] && $arrEstado['marcado']) {
      $this->paginaCadastroMapEnvioCompDigitais->elById('sinMultiplosOrgaos')->click();
    }
    $this->paginaCadastroMapEnvioCompDigitais->salvar();
    sleep(1);

    $objBancoDestino = new DatabaseUtils(CONTEXTO_ORGAO_B);
    $arrFlag = $objBancoDestino->query(
      'select sin_multiplos_orgaos from md_pen_envio_comp_digitais where id_unidade_pen = ?',
      array(self::$remetente['ID_ESTRUTURA'])
    );
    $this->assertNotEmpty($arrFlag, 'Pre-condicao: mapeamento do orgao B para a origem deveria existir.');
    $this->assertEquals(
      'N',
      trim((string) $arrFlag[0]['SIN_MULTIPLOS_ORGAOS']),
      'Envio parcial deveria estar desativado (sin_multiplos_orgaos = N) no orgao B.'
    );

    // Exclui o mapeamento.
    $this->paginaEnvioParcialListar->navegarEnvioParcialListar();
    $this->paginaCadastroMapEnvioCompDigitais->excluirMapeamentosExistentes();
    sleep(1);

    $arrMapeamentos = $objBancoDestino->query('select id_unidade_pen from md_pen_envio_comp_digitais', array());
    $this->assertEmpty($arrMapeamentos, 'Pre-condicao do CT-08: o orgao B nao pode ter mapeamento algum.');

    $this->sairSistema();
  }

  /**
   * CT-08: icone oculto na tela do processo; no Envio Externo, botao Enviar oculto e critica em vermelho.
   */
  #[Depends('test_destino_desativa_envio_parcial_e_exclui_mapeamento')]
  public function test_destino_sem_mapeamento_oculta_sincronizacao_e_bloqueia_devolucao(): void
  {
    $strProtocoloTeste = self::$protocoloTeste->getStrProtocoloFormatado();

    $this->acessarSistema(
      self::$destinatario['URL'],
      self::$destinatario['SIGLA_UNIDADE'],
      self::$destinatario['LOGIN'],
      self::$destinatario['SENHA']
    );

    // Recebimento no destino e assincrono: espera o processo aparecer no controle de processos.
    $this->paginaBase->navegarParaControleProcesso();
    $this->waitUntil(function () use ($strProtocoloTeste) {
      try {
        $this->paginaBase->refresh();
        $this->paginaControleProcesso->abrirProcesso($strProtocoloTeste);
        return true;
      } catch (\Exception $e) {
        return false;
      }
    }, PEN_WAIT_TIMEOUT);

    // Icone de sincronizacao oculto na tela do processo.
    $this->assertFalse(
      $this->paginaProcesso->validarBotaoExiste('Sincronizar Processo'),
      'CT-08: sem mapeamento no destino, o icone "Sincronizar Processo" deve estar oculto.'
    );

    // Envio Externo: botao Enviar oculto.
    $this->paginaProcesso->navegarParaTramitarProcesso();

    $bolBotaoEnviarPresente = true;
    try {
      $this->paginaTramitar->elByXPath("//button[@value='Enviar']");
    } catch (\Exception $e) {
      $bolBotaoEnviarPresente = false;
    }
    $this->assertFalse(
      $bolBotaoEnviarPresente,
      'CT-08: sem mapeamento no destino, o botao Enviar deve estar oculto.'
    );
    sleep(5);
    // Critica em vermelho: bloco de erro (img alt="Erro"). O aviso amarelo de multiplos
    // orgaos tambem usa icone-recusa.svg, mas com alt="Aviso", entao nao serve de seletor.
    $elMensagem = null;
    try {
      $elMensagem = $this->paginaTramitar->elByXPath(
        "//div[contains(@class,'infraAreaAviso')][.//img[@alt='Erro']]//span"
      );
    } catch (\Exception $e) {
      $elMensagem = null;
    }
    $this->assertNotNull($elMensagem, 'CT-08: deveria exibir a critica de devolucao bloqueada no Envio Externo.');

    $strTextoMensagem = $elMensagem->getText();
    $this->assertStringContainsString(
      $strProtocoloTeste,
      $strTextoMensagem,
      'CT-08: a critica deve citar o protocolo do processo.'
    );
    
    sleep(5);
    $this->assertStringContainsString(
      'devolvido para a unidade de origem',
      $strTextoMensagem,
      'CT-08: a critica deve informar que o processo nao pode ser devolvido para a unidade de origem.'
    );
    $this->assertStringContainsString(
      self::$remetente['NOME_UNIDADE'],
      $strTextoMensagem,
      'CT-08: a critica deve citar o nome da unidade de origem.'
    );
    $this->assertStringContainsString(
      'Mapeamento de Envio Parcial',
      $strTextoMensagem,
      'CT-08: a critica deve citar o Mapeamento de Envio Parcial.'
    );

    // Vermelho: #842029 = rgb(132, 32, 41).
    $this->assertStringContainsString(
      '132, 32, 41',
      $elMensagem->getCssValue('color'),
      'CT-08: a critica deve ser exibida em vermelho.'
    );

    $this->sairSistema();
  }

  /**
   * Mapeamento ativo nos dois orgaos (fixture), para o processo ser criado em multiplos orgaos.
   */
  private function criarCenarioMapeamentoAtivo(): void
  {
    // Orgao A: mapeamento para a unidade de destino.
    self::$arrIdMapEnvioParcialOrgaoA = array();
    putenv("DATABASE_HOST=org1-database");
    $objPenMapEnvioParcialFixture = new PenMapEnvioParcialFixture();
    $objMapEnvioParcial = $objPenMapEnvioParcialFixture->carregar([
      'IdEstrutura' => self::$destinatario['ID_REP_ESTRUTURAS'],
      'StrEstrutura' => self::$destinatario['REP_ESTRUTURAS'],
      'IdUnidadePen' => self::$destinatario['ID_ESTRUTURA'],
      'StrUnidadePen' => self::$destinatario['NOME_UNIDADE']
    ]);
    self::$arrIdMapEnvioParcialOrgaoA[] = $objMapEnvioParcial->getDblId();
    (new DatabaseUtils(CONTEXTO_ORGAO_A))->execute(
      'update md_pen_envio_comp_digitais set sin_multiplos_orgaos = ? where id_unidade_pen = ?',
      array('S', self::$destinatario['ID_ESTRUTURA'])
    );

    // Orgao B: mapeamento para a unidade de origem, com envio parcial ativo.
    self::$arrIdMapEnvioParcialOrgaoB = array();
    putenv("DATABASE_HOST=org2-database");
    $objPenMapEnvioParcialFixture = new PenMapEnvioParcialFixture();
    $objMapEnvioParcial = $objPenMapEnvioParcialFixture->carregar([
      'IdEstrutura' => self::$remetente['ID_REP_ESTRUTURAS'],
      'StrEstrutura' => self::$remetente['REP_ESTRUTURAS'],
      'IdUnidadePen' => self::$remetente['ID_ESTRUTURA'],
      'StrUnidadePen' => self::$remetente['NOME_UNIDADE']
    ]);
    self::$arrIdMapEnvioParcialOrgaoB[] = $objMapEnvioParcial->getDblId();
    (new DatabaseUtils(CONTEXTO_ORGAO_B))->execute(
      'update md_pen_envio_comp_digitais set sin_multiplos_orgaos = ? where id_unidade_pen = ?',
      array('S', self::$remetente['ID_ESTRUTURA'])
    );

    putenv("DATABASE_HOST=org1-database");
  }

  public static function tearDownAfterClass(): void
  {
    foreach (array(CONTEXTO_ORGAO_A, CONTEXTO_ORGAO_B) as $strContexto) {
      try {
        $objBanco = new DatabaseUtils($strContexto);
        $objBanco->execute('delete from md_pen_envio_comp_digitais', array());
      } catch (\Exception $e) {
        // ambiente pode nao estar disponivel no encerramento
      }
    }

    parent::tearDownAfterClass();
  }
}
