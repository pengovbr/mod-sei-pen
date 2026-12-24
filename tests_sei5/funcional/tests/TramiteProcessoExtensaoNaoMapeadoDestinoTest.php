<?php

use PHPUnit\Framework\Attributes\{Group,Large,Depends};
use PHPUnit\Framework\AssertionFailedError;

/**
 *
 * Execution Groups
 * #[Group('execute_parallel_group1')]
 */
class TramiteProcessoExtensaoNaoMapeadoDestinoTest extends FixtureCenarioBaseTestCase
{
  public static $remetente;
  public static $destinatario;
  public static $processoTeste;
  public static $documentoTeste;
  public static $protocoloTeste;

  /** Maior id_infra_log do órgão de destino antes do trâmite, para ler só os registros deste cenário. */
  public static $numIdLogInicialDestino = 0;

  /** IDT do trâmite recusado, usado para localizar os registros de log do próprio cenário. */
  public static $numIdTramite = 0;

    /**
     * Teste de trâmite externo de processo contendo extensão não mapeada no destino
     *
     * #[Group('envio')]
     * #[Large]
     * 
     * #[Depends('CenarioBaseTestCase::setUpBeforeClass')]
     *
     * @return void
     */
  public function test_tramitar_processo_contendo_extensao_nao_mapeada_destino()
    {
      // Configuração do dados para teste do cenário
      self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
      self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);
      self::$processoTeste = $this->gerarDadosProcessoTeste(self::$remetente);
      self::$documentoTeste = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_extensao_nao_permitida.docx');

      self::$numIdLogInicialDestino = $this->obterUltimoIdLog(CONTEXTO_ORGAO_B);

      $this->realizarTramiteExternoSemValidacaoNoRemetenteFixture(self::$processoTeste, self::$documentoTeste, self::$remetente, self::$destinatario);
      self::$protocoloTeste = self::$processoTeste["PROTOCOLO"];
      self::$numIdTramite = $this->obterIdTramiteProtocolo(CONTEXTO_ORGAO_A, self::$protocoloTeste);
  }


    /**
     * Teste de verificação do correto envio do processo no sistema remetente
     *
     * #[Group('verificacao_envio')]
     * #[Large]
     *
     * #[Depends('test_tramitar_processo_contendo_extensao_nao_mapeada_destino')]
     *
     * @return void
     */
  public function test_verificar_origem_processo_contendo_extensao_nao_mapeado_destino()
    {
      $orgaosDiferentes = self::$remetente['URL'] != self::$destinatario['URL'];
      $this->acessarSistema(self::$remetente['URL'], self::$remetente['SIGLA_UNIDADE'], self::$remetente['LOGIN'], self::$remetente['SENHA']);

      $this->abrirProcesso(self::$protocoloTeste);

      // 6 - Verificar se situação atual do processo está como bloqueado
      $this->waitUntil(function()  {
          sleep(2);
          $this->paginaBase->refresh();
        try { 
            $this->assertStringContainsString(mb_convert_encoding("Processo aberto somente na unidade", 'UTF-8', 'ISO-8859-1'), $this->paginaProcesso->informacao());
            $this->assertTrue($this->paginaProcesso->processoAberto());
            $this->assertFalse($this->paginaProcesso->processoBloqueado());
            return true;
        } catch (AssertionFailedError $e) {
            return false;
        }
      }, PEN_WAIT_TIMEOUT);

      // Validar histórico de trâmite do processo
      $this->validarHistoricoTramite(self::$destinatario['NOME_UNIDADE'], true, false, true, "O formato docx não é permitido pelo sistema de destino. Lembre-se que cada órgão/entidade tem autonomia na definição de quantos e quais formatos de arquivo são aceitos pelo seu sistema. OBS: A recusa é uma das três formas de conclusão de trâmite. Portanto, não é um erro.");

      // Validar se recibo de trâmite foi armazenado para o processo (envio e conclusão)
      $unidade = mb_convert_encoding(self::$destinatario['NOME_UNIDADE'], "ISO-8859-1");
      $mensagemRecibo = sprintf("Trâmite externo do Processo %s para %s", self::$protocoloTeste, $unidade);
      $this->validarRecibosTramite($mensagemRecibo, true, false);
      $this->validarProcessosTramitados(self::$protocoloTeste, false);

      //Verifica se os ícones de alerta de recusa foram adicionados e se o processo continua aberto na unidade
      $this->paginaBase->navegarParaControleProcesso();
      $this->assertTrue($this->paginaControleProcesso->contemProcesso(self::$protocoloTeste));
      $this->assertTrue($this->paginaControleProcesso->contemAlertaProcessoRecusado(self::$protocoloTeste));
  }


    /**
     * Teste de verificação do correto recebimento do processo contendo apenas um documento interno (gerado)
     *
     * #[Group('verificacao_recebimento')]
     * #[Large]
     *
     * #[Depends('test_verificar_origem_processo_contendo_extensao_nao_mapeado_destino')]
     *
     * @return void
     */
  public function test_verificar_destino_processo_contendo_documento_gerado()
    {
      $this->realizarValidacaoNAORecebimentoProcessoNoDestinatario(self::$destinatario, self::$processoTeste);
  }


    /**
     * A recusa por formato não permitido deve gerar um único registro no log do órgão de destino
     *
     * Issue #1265: validarExtensaoComponentesDigitais já recusa o trâmite no Tramita GOV.BR antes de
     * lançar a exceção, mas a recusa genérica de ProcessarPendenciasRN::receberProcedimento repetia a
     * chamada. O Barramento respondia com o erro 0037 ("não está em uma situação que permite recusa") e
     * um segundo registro, "Falha na recusa de trâmite de processo", era gravado no log do órgão.
     *
     * #[Group('verificacao_recebimento')]
     * #[Large]
     *
     * #[Depends('test_verificar_destino_processo_contendo_documento_gerado')]
     *
     * @return void
     */
  public function test_verificar_registro_unico_de_recusa_no_log_do_destino()
    {
      $this->assertGreaterThan(0, self::$numIdTramite, 'Não foi possível identificar o IDT do trâmite recusado');

      $objBancoDestino = new DatabaseUtils(CONTEXTO_ORGAO_B);

      // Nenhuma falha de recusa deve ser registrada para o trâmite deste cenário
      $arrFalhasRecusa = $objBancoDestino->query(
          "select texto_log from infra_log where id_infra_log > ? and texto_log like ? and texto_log like ?",
          array(self::$numIdLogInicialDestino, '%Falha na recusa%', '%' . self::$numIdTramite . '%')
      );

      $this->assertCount(
          0,
          $arrFalhasRecusa,
          'Recusa duplicada do trâmite ' . self::$numIdTramite . ' gerou falha indevida no log do destino: '
          . substr((string) (isset($arrFalhasRecusa[0]['TEXTO_LOG']) ? $arrFalhasRecusa[0]['TEXTO_LOG'] : ''), 0, 500)
      );

      // E o motivo da recusa deve aparecer uma única vez, e não duplicado
      $arrRegistrosRecusa = $objBancoDestino->query(
          "select texto_log from infra_log where id_infra_log > ? and texto_log like ?",
          array(self::$numIdLogInicialDestino, '%O formato docx%')
      );

      $this->assertCount(
          1,
          $arrRegistrosRecusa,
          'Esperado um único registro de recusa por formato no log do destino, encontrados ' . count($arrRegistrosRecusa)
      );
  }


    /**
     * Maior id_infra_log atual do órgão informado
     *
     * @param  string $strContexto
     * @return int
     */
  private function obterUltimoIdLog($strContexto)
    {
      $objBanco = new DatabaseUtils($strContexto);
      $arrResultado = $objBanco->query('select max(id_infra_log) as maximo from infra_log', array());

      return empty($arrResultado) ? 0 : (int) $arrResultado[0]['MAXIMO'];
  }


    /**
     * Último IDT registrado para o protocolo informado no órgão de origem
     *
     * @param  string $strContexto
     * @param  string $strProtocolo
     * @return int
     */
  private function obterIdTramiteProtocolo($strContexto, $strProtocolo)
    {
      $objBanco = new DatabaseUtils($strContexto);
      $arrResultado = $objBanco->query(
          'select max(id_tramite) as id_tramite from md_pen_componente_digital where protocolo = ?',
          array($strProtocolo)
      );

      return empty($arrResultado) ? 0 : (int) $arrResultado[0]['ID_TRAMITE'];
  }
}
