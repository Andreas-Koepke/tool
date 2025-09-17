<?php

namespace Drupal\tool\Tool;

abstract class DynamicToolBase extends ToolBase implements DynamicToolInterface {

  public function setInputValue($name, $value): self {
    $this->typedInputs->setInputValue($name, $value);
    $this->refineInputDefinitions();
    return $this;
  }

}
