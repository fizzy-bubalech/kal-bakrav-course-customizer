// Initialize CourseCustomizer object to store global state
window.CourseCustomizer = {
  validAnswers: {},
  currentAnswers: {},
  questionsAreRight: {},
  questionsExerciseProperties: {},
  submissionId: null,
  submissionInProgress: false,
  forwardingFinishClick: false,
  initialized: false,
};

// Ensure DOM is fully loaded before starting
function ensureDOMReady() {
  return new Promise((resolve) => {
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", resolve);
    } else {
      resolve();
    }
  });
}

// Validate required dependencies
function validateDependencies() {
  if (typeof myAjax === "undefined" || !myAjax.ajaxurl || !myAjax.nonce) {
    throw new Error("Required myAjax configuration is missing");
  }

  const quizContent = document.querySelector(".wpProQuiz_content");
  if (!quizContent) {
    throw new Error("Quiz content element not found");
  }

  return true;
}

// Set disabled state for all quiz navigation buttons
function setQuizNavigationButtonsDisabled(disabled) {
  try {
    const buttons = {
      back: document.querySelectorAll('.wpProQuiz_button[name="back"]'),
      next: document.querySelectorAll('.wpProQuiz_button[name="next"]'),
      checkSingle: document.querySelectorAll(
        '.wpProQuiz_button[name="checkSingle"]',
      ),
    };

    Object.values(buttons).forEach((buttonGroup) => {
      buttonGroup.forEach((button) => {
        button.disabled = disabled;
      });
    });
  } catch (error) {
    console.error("Error updating quiz buttons:", error);
    throw error;
  }
}

// Disable all quiz navigation buttons
function disableAllQuizNavigationButtons() {
  setQuizNavigationButtonsDisabled(true);
}

// Re-enable all quiz navigation buttons (used for ordinary untracked quizzes)
function enableAllQuizNavigationButtons() {
  setQuizNavigationButtonsDisabled(false);
}
function add_procced_button_tooltip(procced_button){
    const wrapper = document.createElement('span');
    wrapper.style.display = 'inline-block';
    wrapper.style.position = 'relative'; 
    wrapper.style.cursor = 'not-allowed';
    procced_button.parentNode.insertBefore(wrapper, procced_button);
    wrapper.appendChild(procced_button);
}
function add_checkbox() {
  let checkSingleButton = document.querySelector(
    '.wpProQuiz_button[name="checkSingle"]',
  );

  //submition warning checkbox
  if (!checkSingleButton) return;
  const checkbox = document.createElement("input");
  checkbox.type = "checkbox";
  checkbox.id = "confirmCheckbox";
  checkbox.style.marginRight = "5px"; 

  //submition warning label
  const label = document.createElement("label");
  label.dir = "rtl";
  label.htmlFor = "confirmCheckbox";
  label.textContent = "לא תוכל לבצע הזנת תוצאות נוספת! אתה בטוח בנתונים שהזנת?";

  // putting the submition warning checkbox and label right before the submition button
  checkSingleButton.parentNode.insertBefore(label, checkSingleButton);
  checkSingleButton.parentNode.insertBefore(checkbox, label);

  // Add line break between checkbox and button
  const lineBreak = document.createElement("br");
  checkSingleButton.parentNode.insertBefore(lineBreak, checkSingleButton);
  checkSingleButton.style.pointerEvents = "none";
  checkSingleButton.style.cursor = "default";

  // Toggling based on css since the disabled is being used by checker, so both this would have to allow and the checker
  checkbox.addEventListener("change", function () {
    if (this.checked) {
      checkSingleButton.style.pointerEvents = "auto";
      checkSingleButton.style.cursor = "pointer";
    } else {
      checkSingleButton.style.pointerEvents = "none";
      checkSingleButton.style.cursor = "default";
    }
  });
}

// Get quiz ID with validation
function getQuizId() {
  try {
    const quizContent = document.querySelector(".wpProQuiz_content");
    if (!quizContent) {
      throw new Error("Quiz content element not found");
    }

    const quizMetaStr = quizContent.getAttribute("data-quiz-meta");
    if (!quizMetaStr) {
      throw new Error("Quiz meta data not found");
    }

    const quizMeta = JSON.parse(quizMetaStr);
    if (!quizMeta.quiz_post_id) {
      throw new Error("Quiz ID not found in meta data");
    }
    //console.info("Quiz Post ID", quizMeta.quiz_post_id);
    return quizMeta.quiz_post_id;
  } catch (error) {
    console.error("Error getting quiz ID:", error);
    throw error;
  }
}

// Load question exercise properties
async function loadQuestionExerciseProperties() {
  try {
    const quizId = getQuizId();

    const response = await fetch(myAjax.ajaxurl, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded",
      },
      body: new URLSearchParams({
        action: "get_questions_exercise_properties",
        nonce: myAjax.nonce,
        quiz_id: quizId,
      }),
    });

    if (!response.ok) {
      throw new Error(`HTTP error! status: ${response.status}`);
    }

    const data = await response.json();
    if (!data.success) {
      throw new Error(data.error || "Failed to load question properties");
    }

    return data.data;
  } catch (error) {
    console.error("Error loading question properties:", error);
    throw error;
  }
}

// A question is tracked when the server returned a concrete exercise type for
// it. Ordinary LearnDash questions come back with a null exercise_type.
function isTrackedQuestion(questionProperties) {
  return Boolean(
    questionProperties &&
      questionProperties.exercise_type !== null &&
      questionProperties.exercise_type !== undefined,
  );
}

function getTrackedQuestionIds(questionProperties) {
  if (!questionProperties || typeof questionProperties !== "object") {
    return [];
  }

  return Object.keys(questionProperties).filter((questionId) =>
    isTrackedQuestion(questionProperties[questionId]),
  );
}

function hasTrackedQuestions(questionProperties) {
  return getTrackedQuestionIds(questionProperties).length > 0;
}

function reconcileExistingAnswer(questionItem, questionId) {
  const existingAnswer = getAnswerFromQuestionItem(questionItem);
  if (
    existingAnswer === null ||
    existingAnswer === undefined ||
    (typeof existingAnswer === "string" && existingAnswer.trim() === "") ||
    (Array.isArray(existingAnswer) && existingAnswer.length === 0)
  ) {
    return;
  }

  CourseCustomizer.currentAnswers[questionId] = existingAnswer;
  const validationResult = validateAndStoreAnswer(questionId);
  CourseCustomizer.questionsAreRight[questionId] = validationResult === true;
}

// Attach event listeners to questions
function attachQuestionListeners() {
  const questionItems = document.querySelectorAll(".wpProQuiz_listItem");
  if (questionItems.length === 0) {
    console.warn("No question items found in DOM");
    return false;
  }

  questionItems.forEach((questionItem) => {
    try {
      const questionMeta = JSON.parse(
        questionItem.getAttribute("data-question-meta"),
      );
      if (!questionMeta || !questionMeta["question_pro_id"]) {
        console.warn("Invalid question metadata", questionItem);
        return;
      }

      const questionId = questionMeta["question_pro_id"];
      const questionProps =
        CourseCustomizer.questionsExerciseProperties[questionId];

      // Ordinary LearnDash questions keep their native behaviour and never
      // become custom metrics.
      if (!isTrackedQuestion(questionProps)) {
        return;
      }

      CourseCustomizer.questionsAreRight[questionId] = false;

      const inputElement = questionItem.querySelector(
        'input[type="text"], textarea',
      );

      if (questionProps.exercise_type == "TEXT") {
        const radioInputs = questionItem.querySelectorAll(
          'input[type="radio"]'
        );

        if (radioInputs.length > 0) {
          radioInputs.forEach(radioInput => {
            radioInput.addEventListener("focus", () =>
              resetCurrentAnswer(questionId),
            );
            radioInput.addEventListener("click", () =>
              resetCurrentAnswer(questionId),
            );
            radioInput.addEventListener("change", (e) =>
              handleQuestionKeyStroke(e, questionItem, questionId),
            );
          });
          reconcileExistingAnswer(questionItem, questionId);
          return;
        }
      }
      if (inputElement) {
        // For TIME questions, swap the single text box for paired minute/second
        // inputs that pipe their combined value back into the original input.
        if (questionProps.exercise_type === "TIME") {
          setupTimeInputs(questionItem, inputElement, questionId);
        }

        inputElement.addEventListener("focus", () =>
          resetCurrentAnswer(questionId),
        );
        inputElement.addEventListener("click", () =>
          resetCurrentAnswer(questionId),
        );
        // Add both keyup and input listeners to ensure we catch all changes
        inputElement.addEventListener("keyup", (e) =>
          handleQuestionKeyStroke(e, questionItem, questionId),
        );
        inputElement.addEventListener("input", (e) =>
          handleQuestionKeyStroke(e, questionItem, questionId),
        );
        reconcileExistingAnswer(questionItem, questionId);
      }
    } catch (error) {
      console.error("Error attaching listener to question:", error);
    }
  });

  const button = document.querySelector(
    '.wpProQuiz_QuestionButton:not([style*="display: none"])',
  );
  toggleProceedButtonVisibility(button, areAllTrackedQuestionsRight());

  return true;
}
function resetCurrentAnswer(questionId) {
  // Forget the last observed value for this question only, so editing an
  // unchanged value still re-validates it.
  delete CourseCustomizer.currentAnswers[questionId];
}

// For TIME questions: hide the single text box and replace it with two number
// inputs (minutes + seconds). Their combined value is piped back into the
// original (now hidden) input as "MM:SS", and synthetic input/keyup events are
// dispatched on it so the rest of the pipeline (validation, popup, storage)
// keeps working as if the user typed directly into the original box.
function setupTimeInputs(questionItem, originalInput, questionId) {
  // Hide the original text input but keep it in the DOM so all existing
  // selectors and listeners continue to work.
  originalInput.style.display = "none";

  // Container for the new dual-input UI, RTL to match the rest of the quiz.
  const container = document.createElement("div");
  container.className = "time-input-container";
  container.dir = "rtl";
  container.style.cssText =
    "display: inline-flex; gap: 12px; align-items: center; margin: 5px 0;";

  function makeField(labelText, className, max) {
    const wrap = document.createElement("span");
    wrap.style.cssText = "display: inline-flex; align-items: center; gap: 5px;";

    const input = document.createElement("input");
    input.type = "number";
    input.min = "0";
    if (max !== undefined) input.max = String(max);
    input.placeholder = "00";
    input.inputMode = "numeric";
    input.className = className;
    input.style.cssText =
      "width: 60px; text-align: center; padding: 4px; font-size: 16px;";

    const label = document.createElement("label");
    label.textContent = labelText;

    wrap.appendChild(input);
    wrap.appendChild(label);
    return { wrap, input };
  }

  // Minutes are total minutes, so durations above 24 hours are allowed when
  // the exercise bounds permit them. Seconds stay 0-59, matching the server
  // conversion. Anything outside that range fails validation anyway.
  const minutesField = makeField("דקות", "time-minutes-input");
  const secondsField = makeField("שניות", "time-seconds-input", 59);

  container.appendChild(minutesField.wrap);
  container.appendChild(secondsField.wrap);

  // Insert the new UI right after the original input.
  originalInput.parentNode.insertBefore(container, originalInput.nextSibling);

  // Keep the visible minute/second boxes aligned with any value typed before
  // initialization finished, or clear unparseable pre-init text.
  const preExistingSeconds = parseTimeAnswerToSeconds(originalInput.value);
  if (preExistingSeconds !== null) {
    minutesField.input.value = String(Math.floor(preExistingSeconds / 60));
    secondsField.input.value = String(preExistingSeconds % 60);
  } else if (originalInput.value) {
    originalInput.value = "";
  }

  // Tell showAnswerPopup to anchor against the visible container instead of
  // the hidden original input (whose bounding rect would be at 0,0).
  originalInput._popupAnchor = container;

  // Combine the two fields into "MM:SS" and push the value through the
  // original input, dispatching the same events real typing would produce.
  function syncToOriginalInput() {
    const minutes = minutesField.input.value.trim();
    const seconds = secondsField.input.value.trim();

    let combined = "";
    if (minutes !== "" || seconds !== "") {
      // Empty side defaults to "0" so the result always has minutes,
      // which the TIME validator requires.
      const m = minutes === "" ? "0" : minutes;
      const s = seconds === "" ? "0" : seconds;
      combined = `${m}:${s}`;
    }

    originalInput.value = combined;
    originalInput.dispatchEvent(new Event("input", { bubbles: true }));
    originalInput.dispatchEvent(new Event("keyup", { bubbles: true }));
  }

  [minutesField.input, secondsField.input].forEach((inp) => {
    inp.addEventListener("input", syncToOriginalInput);
    inp.addEventListener("focus", () => resetCurrentAnswer(questionId));
    inp.addEventListener("click", () => resetCurrentAnswer(questionId));
  });
}

// Handle keystrokes in question inputs
function handleQuestionKeyStroke(e, questionItem, questionId) {
  try {
    const button = document.querySelector(
      '.wpProQuiz_QuestionButton:not([style*="display: none"])',
    );

    if (hasAnswerChanged(questionItem, questionId)) {
      const validationResult = validateAndStoreAnswer(questionId);

      const inputElement = questionItem.querySelector(
        'input[type="text"], textarea',
      );
      if (inputElement) {
        // For TIME questions the original input is hidden, so anchor the popup
        // to the visible minute/second container instead.
        const popupAnchor = inputElement._popupAnchor || inputElement;
        showAnswerPopup(
          popupAnchor,
          validationResult === true ? "✓" : validationResult,
          validationResult === true,
        );
      }

      CourseCustomizer.questionsAreRight[questionId] =
        validationResult === true;

      const allTrackedQuestionsValid = areAllTrackedQuestionsRight();
      toggleProceedButtonVisibility(button, allTrackedQuestionsValid);
    }
  } catch (error) {
    console.error("Error handling question keystroke:", error);
  }
}

// Check if the answer for this question has changed since it was last seen.
function hasAnswerChanged(questionItem, questionId) {
  const newAnswer = getAnswerFromQuestionItem(questionItem);
  if (newAnswer !== CourseCustomizer.currentAnswers[questionId]) {
    CourseCustomizer.currentAnswers[questionId] = newAnswer;
    return true;
  }
  return false;
}

// Submission is enabled only when every tracked question is valid. Ordinary
// LearnDash questions are not part of this check, and an empty map never
// enables custom submission.
function areAllTrackedQuestionsRight() {
  const questionIds = getTrackedQuestionIds(
    CourseCustomizer.questionsExerciseProperties,
  );
  return (
    questionIds.length > 0 &&
    questionIds.every(
      (questionId) => CourseCustomizer.questionsAreRight[questionId] === true,
    )
  );
}

// Get answer from question item
function getAnswerFromQuestionItem(questionItem) {
  try {
    const questionType = questionItem.dataset.type;
    let answer;

    switch (questionType) {
      case "single":
        const checkedRadio = questionItem.querySelector(
          'input[type="radio"]:checked',
        );
        if (checkedRadio) {
            let label = checkedRadio.closest('label');
            if (!label && checkedRadio.id) {
              label = questionItem.querySelector(`label[for="${checkedRadio.id}"]`);
            }
            answer = label ? label.innerText.trim() : checkedRadio.value;
          } else {
            answer = null;
          }
        break;
      case "multiple":
        answer = Array.from(
          questionItem.querySelectorAll('input[type="checkbox"]:checked'),
        ).map((cb) => cb.value);
        break;
      case "free_answer":
      case "essay":
        const input = questionItem.querySelector(
          'input[type="text"], textarea',
        );
        answer = input ? input.value : null;
        break;
      default:
        console.warn("Unknown question type:", questionType);
        answer = null;
    }

    return answer;
  } catch (error) {
    console.error("Error getting answer from question item:", error);
    return null;
  }
}

// Show answer popup
function showAnswerPopup(inputElement, message, isValid) {
  try {
    // Remove existing popup
    const existingPopup = document.getElementById("answerPopup");
    if (existingPopup) {
      existingPopup.remove();
    }

    // Create new popup
    const popup = document.createElement("div");
    popup.id = "answerPopup";
    popup.textContent = message;
    popup.style.cssText = `
            position: absolute;
            color: white;
            padding: 10px;
            border-radius: 5px;
            font-size: 14px;
            z-index: 1000;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
            background-color: ${isValid ? "#4CAF50" : "#ff6b6b"};
        `;

    const rect = inputElement.getBoundingClientRect();
    popup.style.top = `${rect.bottom + window.scrollY + 5}px`;
    popup.style.left = `${rect.left + window.scrollX}px`;

    document.body.appendChild(popup);

    setTimeout(() => {
      popup.remove();
    }, 5000);
  } catch (error) {
    console.error("Error showing answer popup:", error);
  }
}

// Parse MM:SS or HH:MM:SS into total seconds, mirroring the server conversion
// in ASTCC_Utilities::time_to_seconds(). Bare seconds are ambiguous and are
// rejected. Total minutes above 59 and hours above 23 stay valid; the exercise
// min/max bounds decide whether the duration is acceptable.
function parseTimeAnswerToSeconds(answer) {
  if (typeof answer !== "string") return null;

  const parts = answer.trim().split(":");
  if (parts.length !== 2 && parts.length !== 3) return null;

  const values = [];
  for (const part of parts) {
    if (!/^\d+$/.test(part)) return null;
    const value = Number(part);
    if (!Number.isSafeInteger(value)) return null;
    values.push(value);
  }

  let hours = 0;
  let minutes;
  let seconds;
  if (values.length === 3) {
    [hours, minutes, seconds] = values;
    if (minutes > 59 || seconds > 59) return null;
  } else {
    [minutes, seconds] = values;
    if (seconds > 59) return null;
  }

  const total = hours * 3600 + minutes * 60 + seconds;
  return Number.isSafeInteger(total) ? total : null;
}

// Validate answer
function isAnswerValid(answer, exercise_type, min = 1, max = 9999) {
  try {
    if (exercise_type === "TIME") {
      const time = parseTimeAnswerToSeconds(answer);
      if (time === null) return "X";

      if (time < min) return "מהר מדי";
      if (time > max) return "לאט מדי";
    } else if (exercise_type === "COUNT") {
      if (typeof answer === "string") {
        answer = answer.trim();
        if (!/^\d+$/.test(answer)) return "X";
      }

      const numAnswer = Number(answer);
      if (isNaN(numAnswer) || !Number.isInteger(numAnswer)) return "X";
      if (numAnswer < min || numAnswer > max) return "בטוח? תבדוק שוב";
    } else {

      if (typeof answer === "string") {
        //console.log("detected a valid text answer")
        answer = answer.trim();
        if (answer.length > max || answer.length < min) return "תשובה ארוכה מדי";
      }
    }

    return true;
  } 
  catch (error) {
    console.error("Error validating answer:", error);
    return "X";
  }
}


// Validate and store answer
function validateAndStoreAnswer(questionId) {
  try {
    const answer = CourseCustomizer.currentAnswers[questionId];
    const questionExercise =
      CourseCustomizer.questionsExerciseProperties[questionId];

    if (!isTrackedQuestion(questionExercise)) {
      console.error(
        "Question exercise properties not found for ID:",
        questionId,
      );
      delete CourseCustomizer.validAnswers[questionId];
      return "X";
    }

    const min = parseInt(questionExercise.min);
    const max = parseInt(questionExercise.max);
    const exerciseType = questionExercise.exercise_type;
    if (!exerciseType || Number.isNaN(min) || Number.isNaN(max)) {
      console.error(
        "Question exercise properties are incomplete for ID:",
        questionId,
      );
      delete CourseCustomizer.validAnswers[questionId];
      return "X";
    }

    const validationResult = isAnswerValid(answer, exerciseType, min, max);
    if (validationResult === true) {
      storeValidAnswer(answer, questionId);
    } else {
      delete CourseCustomizer.validAnswers[questionId];
    }

    return validationResult;
  } catch (error) {
    console.error("Error validating and storing answer:", error);
    return "X";
  }
}

// Store valid answer
function storeValidAnswer(answer, questionId) {
  CourseCustomizer.validAnswers[questionId] = answer;
  //console.log(CourseCustomizer.validAnswers);
}

// Toggle proceed button visibility
function toggleProceedButtonVisibility(button, isValid) {
  if (button) {
    button.disabled = !isValid;
  }
}

function getSubmissionId() {
  if (!CourseCustomizer.submissionId) {
    CourseCustomizer.submissionId = globalThis.crypto?.randomUUID?.() ??
      `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}-${Math.random().toString(36).slice(2)}`;
  }
  return CourseCustomizer.submissionId;
}

function clearInitializationError() {
  try {
    const existing = document.getElementById("courseCustomizerError");
    if (existing) {
      existing.remove();
    }
  } catch (error) {
    console.error("Error clearing initialization error:", error);
  }
}

// Submit all answers
async function submitAllAnswers() {
  if (CourseCustomizer.submissionInProgress) return false;
  if (!areAllTrackedQuestionsRight()) return false;
  CourseCustomizer.submissionInProgress = true;
  clearInitializationError();

  try {
    const bodyParams = new URLSearchParams({
      action: "save_quiz_results",
      quizData: JSON.stringify(CourseCustomizer.validAnswers),
      quiz_id: getQuizId(),
      submission_id: getSubmissionId(),
      nonce: myAjax.nonce,
    });
    const fetchOptions = {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded",
      },
      body: bodyParams,
    };
    if (bodyParams.toString().length < 60000) {
      fetchOptions.keepalive = true;
    }

    const response = await fetch(myAjax.ajaxurl, fetchOptions);

    if (!response.ok) {
      throw new Error(`HTTP error! status: ${response.status}`);
    }

    const data = await response.json();
    if (!data.success) {
      throw new Error(JSON.stringify(data) + "Failed to save quiz results");
    }

    if (data.data?.redirect_url) {
      setTimeout(() => {
        window.location.href = data.data.redirect_url;
      }, 3000);
    }

    CourseCustomizer.submissionId = null;
    return true;
  } catch (error) {
    console.error("Error submitting answers:", error);
    // Keep the answers and submission ID intact so retrying reuses the same
    // attempt identity. The server treats a same-ID retry as idempotent.
    showInitializationError(
      "There was an error saving your answers. Please try again.",
    );
    return false;
  } finally {
    CourseCustomizer.submissionInProgress = false;
  }
}

function findQuizButton(target) {
  if (!target) return null;
  if (typeof target.closest === "function") {
    return target.closest(".wpProQuiz_button");
  }
  return target.classList?.contains?.("wpProQuiz_button") ? target : null;
}

function isFinishQuizButton(button) {
  if (!button) return false;
  const buttonText = String(button.value || button.textContent || "").trim();
  if (
    ["Finish Quiz", "סיים מבדק", "סיים מבחן", "סיום מבדק", "סיום מבחן"].includes(
      buttonText,
    )
  ) {
    return true;
  }
  if (button.name === "checkSingle") {
    return (
      !buttonText.toLowerCase().includes("summary") &&
      !buttonText.includes("סיכום")
    );
  }
  return false;
}

function forwardFinishButtonClick(button) {
  if (!button || typeof button.click !== "function") return;
  button.disabled = false;
  CourseCustomizer.forwardingFinishClick = true;
  try {
    button.click();
  } finally {
    CourseCustomizer.forwardingFinishClick = false;
  }
}

// Handle button clicks in the capture phase so custom saving finishes before
// LearnDash's native handler locks the quiz and consumes the attempt.
function handleButtonClick(e) {
  try {
    const button = findQuizButton(e.target);
    if (!button) return;

    if (!isFinishQuizButton(button)) {
      CourseCustomizer.currentAnswers = {};
      return;
    }

    if (CourseCustomizer.forwardingFinishClick) {
      CourseCustomizer.forwardingFinishClick = false;
      return;
    }

    if (typeof e.preventDefault === "function") {
      e.preventDefault();
    }
    if (typeof e.stopPropagation === "function") {
      e.stopPropagation();
    }
    if (typeof e.stopImmediatePropagation === "function") {
      e.stopImmediatePropagation();
    }

    if (
      CourseCustomizer.submissionInProgress ||
      !areAllTrackedQuestionsRight()
    ) {
      return;
    }

    button.disabled = true;
    submitAllAnswers()
      .then((saved) => {
        if (saved) {
          forwardFinishButtonClick(button);
        } else {
          button.disabled = !areAllTrackedQuestionsRight();
        }
      })
      .catch(() => {
        button.disabled = !areAllTrackedQuestionsRight();
      });
  } catch (error) {
    console.error("Error handling button click:", error);
  }
}
function showInitializationError(message) {
  try {
    const existing = document.getElementById("courseCustomizerError");
    if (existing) {
      existing.remove();
    }

    const error = document.createElement("div");
    error.id = "courseCustomizerError";
    error.setAttribute("role", "alert");
    error.textContent = message;
    error.style.cssText =
      "background:#b32d2e;color:#fff;padding:10px;margin:10px 0;border-radius:4px;";

    const quizContent = document.querySelector(".wpProQuiz_content");
    const container = quizContent || document.body;
    if (container) {
      container.prepend(error);
    }
  } catch (error) {
    console.error("Error showing initialization error:", error);
  }
}

// Main initialization function
async function init() {
  try {
    // Validate dependencies first
    validateDependencies();

    // Fail closed while loading question properties so an autostart quiz
    // cannot be submitted natively before tracking state is known.
    disableAllQuizNavigationButtons();

    // Load all required data concurrently
    const [questionProperties] = await Promise.all([
      loadQuestionExerciseProperties(),
    ]);

    // Set the loaded data to CourseCustomizer
    CourseCustomizer.questionsExerciseProperties = questionProperties;
    //console.log("Question exercies properties", CourseCustomizer.questionsExerciseProperties);

    if (!hasTrackedQuestions(questionProperties)) {
      // An ordinary quiz has no tracked questions by design. Restore native
      // LearnDash behaviour and do not show an error for it.
      enableAllQuizNavigationButtons();
      console.info("No tracked quiz questions found; custom handling disabled.");
      return;
    }

    // Attach listeners only after data is loaded
    attachQuestionListeners();

    //Add the submit checkbox
    add_checkbox();

    // Add click handler in capture phase so custom save completes before LearnDash finishes
    document.addEventListener("click", handleButtonClick, true);

    // Mark as initialized
    CourseCustomizer.initialized = true;

    console.info("Quiz initialization completed successfully");
  } catch (error) {
    console.error("Failed to initialize quiz:", error);
    showInitializationError(
      "אירעה שגיאה בטעינת המבדק. יש לרענן את העמוד לפני השליחה. (Custom answer tracking failed to initialize.)",
    );
    throw error;
  }
}

// Start the application with proper error handling
async function startApplication() {
  try {
    // Ensure DOM is ready before starting
    await ensureDOMReady();

    // Initialize the application
    await init();

    console.info("Course Customizer started successfully");
  } catch (error) {
    console.error("Failed to start application:", error);
  }
}

// Start the application when the script loads
startApplication();
