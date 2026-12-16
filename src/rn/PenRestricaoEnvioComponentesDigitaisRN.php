<?php

require_once DIR_SEI_WEB . '/SEI.php';

/**
 * Description of PenUnidadeEnvioRN
 */
class PenRestricaoEnvioComponentesDigitaisRN extends InfraRN
{
  public function possuiMapeamentoEnvioParcialAtivoMultiplosOrgaos($numIdEstrutura, $numIdUnidadePen, $strSinMultiplosOrgaos = null)
    {
    if (InfraString::isBolVazia($numIdEstrutura) || InfraString::isBolVazia($numIdUnidadePen)) {
      return false;
    }

      $objDTO = new PenRestricaoEnvioComponentesDigitaisDTO();
      $objDTO->setNumIdEstrutura($numIdEstrutura);
      $objDTO->setNumIdUnidadePen($numIdUnidadePen);
    if (!InfraString::isBolVazia($strSinMultiplosOrgaos)) {
        $objDTO->setStrSinMultiplosOrgaos($strSinMultiplosOrgaos);
    }

      return $this->contar($objDTO) > 0;
  }

  /**
   * Conta os processos abertos (envio aberto e sincronizado) cujo ultimo tramite de envio foi para o
   * destino mapeado (repositorio + unidade do PEN). Usado para avisar, antes de excluir o mapeamento ou
   * desabilitar o envio aberto, que os novos envios para o destino passarao a ser feitos de forma fechada.
   *
   * @param  int|string $numIdRepositorio Repositorio de estruturas do destino
   * @param  int|string $numIdUnidadePen  Unidade do PEN (estrutura) de destino
   * @return int
   */
  public function contarProcessosAbertosDestino($numIdRepositorio, $numIdUnidadePen)
  {
    if (InfraString::isBolVazia($numIdRepositorio) || InfraString::isBolVazia($numIdUnidadePen)) {
      return 0;
    }

    $objBanco = $this->getObjInfraIBanco();

    // 1) Processos com tramite de envio para o destino
    $objTramiteDTO = new TramiteDTO();
    $objTramiteDTO->retNumIdProcedimento();
    $objTramiteDTO->setNumIdRepositorioDestino($numIdRepositorio);
    $objTramiteDTO->setNumIdEstruturaDestino($numIdUnidadePen);
    $objTramiteDTO->setStrStaTipoTramite(ProcessoEletronicoRN::$STA_TIPO_TRAMITE_ENVIO);
    $objTramiteDTO->setStrStaTipoProtocolo(ProcessoEletronicoRN::$STA_TIPO_PROTOCOLO_PROCESSO);
    $arrObjTramiteDTO = (new TramiteBD($objBanco))->listar($objTramiteDTO);

    $arrIdProcedimento = array_values(array_unique(array_map(
        function ($objTramite) {
          return $objTramite->getNumIdProcedimento();
        },
        $arrObjTramiteDTO
    )));
    if (empty($arrIdProcedimento)) {
      return 0;
    }

    // 2) Mantem apenas os processos cujo ultimo tramite de envio foi para este destino
    $objTramiteDTO = new TramiteDTO();
    $objTramiteDTO->retNumIdProcedimento();
    $objTramiteDTO->retNumIdRepositorioDestino();
    $objTramiteDTO->retNumIdEstruturaDestino();
    $objTramiteDTO->setNumIdProcedimento($arrIdProcedimento, InfraDTO::$OPER_IN);
    $objTramiteDTO->setStrStaTipoTramite(ProcessoEletronicoRN::$STA_TIPO_TRAMITE_ENVIO);
    $objTramiteDTO->setStrStaTipoProtocolo(ProcessoEletronicoRN::$STA_TIPO_PROTOCOLO_PROCESSO);
    $objTramiteDTO->setOrdNumIdTramite(InfraDTO::$TIPO_ORDENACAO_DESC);
    $arrObjTramiteDTO = (new TramiteBD($objBanco))->listar($objTramiteDTO);

    $arrUltimoEnvioParaDestino = [];
    foreach ($arrObjTramiteDTO as $objTramite) {
      $numIdProcedimento = $objTramite->getNumIdProcedimento();
      if (isset($arrUltimoEnvioParaDestino[$numIdProcedimento])) {
        continue;
      }
      $arrUltimoEnvioParaDestino[$numIdProcedimento] = (
          $objTramite->getNumIdRepositorioDestino() == $numIdRepositorio
          && $objTramite->getNumIdEstruturaDestino() == $numIdUnidadePen
      );
    }
    $arrIdProcedimento = array_keys(array_filter($arrUltimoEnvioParaDestino));
    if (empty($arrIdProcedimento)) {
      return 0;
    }

    // 3) Processos enviados no modo aberto e sincronizado (multiplos orgaos)
    $objAtividadeDTO = new AtividadeDTO();
    $objAtividadeDTO->retDblIdProtocolo();
    $objAtividadeDTO->setDblIdProtocolo($arrIdProcedimento, InfraDTO::$OPER_IN);
    $objAtividadeDTO->setNumIdTarefa(
        ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_ENVIO_MULTIPLOS_ORGAOS)
    );
    $arrObjAtividadeDTO = (new AtividadeBD($objBanco))->listar($objAtividadeDTO);

    $arrIdAbertos = array_unique(array_map(
        function ($objAtividade) {
          return $objAtividade->getDblIdProtocolo();
        },
        $arrObjAtividadeDTO
    ));

    return count($arrIdAbertos);
  }


    /**
     * Inicializa o obj do banco da Infra
     *
     * @return obj
     */
  protected function inicializarObjInfraIBanco()
    {
      return BancoSEI::getInstance();
  }

    /**
     * Método utilizado para listagem de dados.
     *
     * @return array
     * @throws InfraException
     */
  protected function listarConectado(PenRestricaoEnvioComponentesDigitaisDTO $objDTO)
    {
    try {
        //Valida Permissao
        SessaoSEI::getInstance()->validarAuditarPermissao(
            'pen_map_envio_parcial_listar',
            __METHOD__,
            $objDTO
        );
        $objBD = new PenRestricaoEnvioComponentesDigitaisBD($this->getObjInfraIBanco());
        return $objBD->listar($objDTO);
    } catch (Exception $e) {
        throw new InfraException('Módulo do Tramita: Erro listando Unidades.', $e);
    }
  }

    /**
     * Método utilizado para consulta de dados.
     *
     * @return array
     * @throws InfraException
     */
  protected function consultarControlado(PenRestricaoEnvioComponentesDigitaisDTO $objDTO)
    {
    try {
        //Valida Permissao
        SessaoSEI::getInstance()->validarAuditarPermissao(
            'pen_map_envio_parcial_visualizar',
            __METHOD__,
            $objDTO
        );
        $objBD = new PenRestricaoEnvioComponentesDigitaisBD($this->inicializarObjInfraIBanco());
        return $objBD->consultar($objDTO);
    } catch (Exception $e) {
        throw new InfraException('Módulo do Tramita: Erro consultar mapeamento de unidades.', $e);
    }
  }

    /**
     * Método utilizado para alteração de dados.
     *
     * @return array
     * @throws InfraException
     */
  protected function alterarControlado(PenRestricaoEnvioComponentesDigitaisDTO $objDTO)
    {
    try {
        //Valida Permissao
        SessaoSEI::getInstance()->validarAuditarPermissao(
            'pen_map_envio_parcial_atualizar',
            __METHOD__,
            $objDTO
        );
        $objBD = new PenRestricaoEnvioComponentesDigitaisBD($this->inicializarObjInfraIBanco());
        return $objBD->alterar($objDTO);
    } catch (Exception $e) {
      throw new InfraException('Erro alterando mapeamento de unidades.', $e);
    }
  }

    /**
     * Método utilizado para cadastro de dados.
     *
     * @return array
     * @throws InfraException
     */
  protected function cadastrarConectado(PenRestricaoEnvioComponentesDigitaisDTO $objDTO)
    {
    try {
        //Valida Permissao
        SessaoSEI::getInstance()->validarAuditarPermissao(
            'pen_map_envio_parcial_salvar',
            __METHOD__,
            $objDTO
        );
        $objBD = new PenRestricaoEnvioComponentesDigitaisBD($this->inicializarObjInfraIBanco());
        return $objBD->cadastrar($objDTO);
    } catch (Exception $e) {
      throw new InfraException('Erro cadastrando mapeamento de unidades.', $e);
    }
  }

    /**
     * Método utilizado para exclusão de dados.
     *
     * @return array
     * @throws InfraException
     */
  protected function excluirControlado(PenRestricaoEnvioComponentesDigitaisDTO $objDTO)
    {
    try {
        //Valida Permissao
        SessaoSEI::getInstance()->validarAuditarPermissao(
            'pen_map_envio_parcial_excluir',
            __METHOD__,
            $objDTO
        );
        $objBD = new PenRestricaoEnvioComponentesDigitaisBD($this->inicializarObjInfraIBanco());
        return $objBD->excluir($objDTO);
    } catch (Exception $e) {
      throw new InfraException('Erro excluindo mapeamento de unidades.', $e);
    }
  }

    /**
     * Método utilizado para contagem de unidades mapeadas
     *
     * @param  PenRestricaoEnvioComponentesDigitaisDTO $objUnidadeDTO
     * @return array
     * @throws InfraException
     */
  protected function contarConectado(PenRestricaoEnvioComponentesDigitaisDTO $objDTO)
    {
    try {
        //Valida Permissao
        $objBD = new PenRestricaoEnvioComponentesDigitaisBD($this->getObjInfraIBanco());
        return $objBD->contar($objDTO);
    } catch (Exception $e) {
      throw new InfraException('Erro contando mapeamento de unidades.', $e);
    }
  }
}
